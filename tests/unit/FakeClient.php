<?php
declare(strict_types=1);

namespace Frenet\Tests;

use Frenet\Http\Client;
use Frenet\Http\Exception as HttpException;
use Frenet\Http\Response;

/**
 * Client that answers from a queue instead of the network and keeps every request it received.
 */
final class FakeClient extends Client {
	/**
	 * @var array<int, array{url: string, body: string, headers: array<string, string>, timeout: int}>
	 */
	public array $sent = [];

	/**
	 * @param array<int, HttpException|Response> $answers
	 */
	public function __construct(private array $answers) {}

	/**
	 * Keeps each request and answers it with the next answer of the queue, a transport failure staying as the answer.
	 *
	 * @param string                    $url
	 * @param array<int|string, string> $bodies
	 * @param array<string, string>     $headers
	 * @param int                       $timeout
	 *
	 * @return array<int|string, HttpException|Response>
	 */
	public function postAll(string $url, array $bodies, array $headers, int $timeout): array {
		$answers = [];

		foreach ($bodies as $key => $body) {
			$this->sent[] = ['url' => $url, 'body' => $body, 'headers' => $headers, 'timeout' => $timeout];
			$answers[$key] = array_shift($this->answers) ?? new Response(500, '');
		}

		return $answers;
	}
}
