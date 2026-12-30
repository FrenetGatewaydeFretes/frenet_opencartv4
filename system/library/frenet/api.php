<?php
namespace Frenet;

use Frenet\Http\Client;
use Frenet\Http\Exception as HttpException;
use Frenet\Http\Response;
use Frenet\Quote\Cache;
use Frenet\Quote\Exception;
use Frenet\Quote\Parser;
use Frenet\Quote\Request;
use Frenet\Quote\Result;
use Frenet\Quote\UnavailableException;
use Throwable;

/**
 * Quotes through the Frenet REST API over HTTPS or the cache, retrying failures in the time limit, logging each reason.
 */
class Api {
	/**
	 * @var string
	 */
	public const QUOTE_URL = 'https://api.frenet.com.br/shipping/quote';

	/**
	 * @var int
	 */
	private const RETRY_DELAY = 300000;

	/**
	 * @var int
	 */
	private int $sent = 0;

	public function __construct(
		private Client $client,
		private Cache $cache,
		private Log $log,
		private string $token,
		private string $opencart_version,
		private int $timeout,
		private int $attempts,
		private string $quote_url = self::QUOTE_URL
	) {}

	/**
	 * Services for the request from the cache or the API, retrying timeouts, 408, 429, 5xx and unreadable answers only.
	 *
	 * @param Request $request
	 *
	 * @throws UnavailableException
	 *
	 * @return Result
	 */
	public function quote(Request $request): Result {
		$result = $this->quoteAll([$request])[0];

		if ($result instanceof UnavailableException) {
			throw $result;
		}

		return $result;
	}

	/**
	 * Quotes the requests at the same time, each from the cache or the API once even when repeated, with the attempts.
	 *
	 * @param array<int|string, Request> $requests
	 *
	 * @return array<int|string, Result|UnavailableException>
	 */
	public function quoteAll(array $requests): array {
		$results = [];
		$bodies = [];
		$keys = [];
		$owners = [];
		$copies = [];
		$attempts = max(1, $this->attempts);
		$headers = $this->getHeaders();

		foreach ($requests as $index => $request) {
			$payload = $request->toArray();
			$body = json_encode($payload);

			if ($body === false) {
				$results[$index] = new UnavailableException(
					'Could not encode the quote request: ' . json_last_error_msg()
				);

				continue;
			}

			$keys[$index] = $this->cache->getKey($this->token, $body);

			if (isset($owners[$keys[$index]])) {
				$copies[$index] = $owners[$keys[$index]];

				continue;
			}

			$owners[$keys[$index]] = $index;
			$cached = $this->readCache($keys[$index]);

			if ($cached !== null) {
				$this->log->debug(
					'Quote served from the cache',
					$this->label(['key' => $keys[$index], 'body' => $payload], $requests, $index)
				);
				$results[$index] = $cached;

				continue;
			}

			$bodies[$index] = $body;
			$this->log->debug(
				'Quote request',
				$this->label(
					['url' => $this->quote_url, 'headers' => $headers, 'body' => $payload],
					$requests,
					$index
				)
			);
		}

		$errors = [];

		for ($attempt = 1; $attempt <= $attempts && $bodies !== []; $attempt++) {
			if ($attempt > 1) {
				usleep(self::RETRY_DELAY);
			}

			$this->sent += count($bodies);

			foreach ($this->client->postAll($this->quote_url, $bodies, $headers, $this->timeout) as $index => $answer) {
				$label = count($requests) > 1 ? ' (' . $index . ')' : '';

				if ($answer instanceof HttpException) {
					$errors[$index] = $answer->getMessage();
					$this->logAttempt($attempt, $attempts, $errors[$index] . $label);

					continue;
				}

				$this->log->debug(
					'Quote response',
					$this->label(
						[
							'attempt' => $attempt,
							'status'  => $answer->getStatusCode(),
							'body'    => $answer->getBody()
						],
						$requests,
						$index
					)
				);

				if ($answer->isRefused()) {
					$results[$index] = new UnavailableException(
						'The Frenet API refused the quote with ' . $this->describe($answer) . ' (not retried)',
						$answer->getStatusCode()
					);
					unset($bodies[$index]);

					continue;
				}

				if (!$answer->isSuccessful()) {
					$errors[$index] = $this->describe($answer);
					$this->logAttempt($attempt, $attempts, $errors[$index] . $label);

					continue;
				}

				try {
					$result = (new Parser())->parse($answer->getBody());
				} catch (Exception $exception) {
					$errors[$index] = $exception->getMessage();
					$this->logAttempt($attempt, $attempts, $errors[$index] . $label);

					continue;
				}

				if ($result->getServices() !== []) {
					$this->writeCache($keys[$index], $answer->getBody());
				}

				$results[$index] = $result;
				unset($bodies[$index]);
			}
		}

		foreach (array_keys($bodies) as $index) {
			$results[$index] = new UnavailableException(
				'The Frenet API gave no usable answer after ' . $attempts . ' attempt(s). Last error: '
					. ($errors[$index] ?? '')
			);
		}

		foreach ($copies as $index => $owner) {
			$results[$index] = $results[$owner];
		}

		$ordered = [];

		foreach (array_keys($requests) as $index) {
			$ordered[$index] = $results[$index];
		}

		return $ordered;
	}

	/**
	 * Requests sent to the Frenet API so far, retries included, cached answers and repeated requests left out.
	 *
	 * @return int
	 */
	public function getSentCount(): int {
		return $this->sent;
	}

	/**
	 * Adds the key of the request to the log context when several requests are sent together.
	 *
	 * @param array<string, mixed>       $context
	 * @param array<int|string, Request> $requests
	 * @param int|string                 $index
	 *
	 * @return array<string, mixed>
	 */
	private function label(array $context, array $requests, int|string $index): array {
		return count($requests) > 1 ? ['request' => $index] + $context : $context;
	}

	/**
	 * Headers of every quote: JSON, the token and a User-Agent with the module and the OpenCart versions.
	 *
	 * @return array<string, string>
	 */
	private function getHeaders(): array {
		return [
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
			'User-Agent'   => 'Frenet-' . Request::PLATFORM_NAME . '/' . Module::VERSION
				. ' (OpenCart ' . $this->opencart_version . ')',
			'token' => $this->token
		];
	}

	/**
	 * Cached answer, with any cache failure treated as a miss so the quote still reaches the API.
	 *
	 * @param string $key
	 *
	 * @return Result|null
	 */
	private function readCache(string $key): ?Result {
		try {
			$body = $this->cache->get($key);

			return $body !== null ? (new Parser())->parse($body) : null;
		} catch (Throwable $exception) {
			$this->log->error('Quote cache could not be read, asking the Frenet API: ' . $exception->getMessage());

			return null;
		}
	}

	/**
	 * Stores the answer, logging a cache failure instead of losing a quote the API already answered.
	 *
	 * @param string $key
	 * @param string $body
	 *
	 * @return void
	 */
	private function writeCache(string $key, string $body): void {
		try {
			$this->cache->set($key, $body);
		} catch (Throwable $exception) {
			$this->log->error('Quote cache could not be written: ' . $exception->getMessage());
		}
	}

	/**
	 * Records why one attempt failed, with its number among the attempts allowed.
	 *
	 * @param int    $attempt
	 * @param int    $attempts
	 * @param string $error
	 *
	 * @return void
	 */
	private function logAttempt(int $attempt, int $attempts, string $error): void {
		$this->log->error('Quote attempt ' . $attempt . '/' . $attempts . ' failed: ' . $error);
	}

	/**
	 * HTTP status of an answer, with the Message of the Frenet API when it sends one.
	 *
	 * @param Response $response
	 *
	 * @return string
	 */
	private function describe(Response $response): string {
		$data = json_decode($response->getBody(), true);
		$message = is_array($data) && is_scalar($data['Message'] ?? null) ? trim((string)$data['Message']) : '';

		return 'HTTP ' . $response->getStatusCode() . ($message !== '' ? ': ' . $message : '');
	}
}
