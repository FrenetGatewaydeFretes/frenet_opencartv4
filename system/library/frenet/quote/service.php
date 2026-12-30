<?php
namespace Frenet\Quote;

/**
 * Shipping service offered in a quote, with the price and the delivery time the Frenet API returned.
 */
class Service {
	public function __construct(
		private string $code,
		private string $description,
		private float $price,
		private int $delivery_time,
		private string $carrier = '',
		private string $message = ''
	) {}

	/**
	 * Code of the service in the Frenet API, unique within a quote.
	 *
	 * @return string
	 */
	public function getCode(): string {
		return $this->code;
	}

	/**
	 * Name of the service as the Frenet API describes it.
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return $this->description;
	}

	/**
	 * Name of the carrier of the service, such as Correios or Jadlog.
	 *
	 * @return string
	 */
	public function getCarrier(): string {
		return $this->carrier;
	}

	/**
	 * Shipping price in the currency of the quote.
	 *
	 * @return float
	 */
	public function getPrice(): float {
		return $this->price;
	}

	/**
	 * Delivery time in days, 0 when the Frenet API did not return one.
	 *
	 * @return int
	 */
	public function getDeliveryTime(): int {
		return $this->delivery_time;
	}

	/**
	 * Note the Frenet API sent with the service, such as a delivery restriction, empty when there is none.
	 *
	 * @return string
	 */
	public function getMessage(): string {
		return $this->message;
	}

	/**
	 * Name shown at checkout: template with %s for the service, %d for the days, and the API message in parentheses.
	 *
	 * @param string $template
	 * @param int    $additional_days
	 *
	 * @return string
	 */
	public function getTitle(string $template, int $additional_days): string {
		$description = self::escape($this->description);
		$days = $this->delivery_time + max(0, $additional_days);
		$title = $template === '' || $days < 1
			? $description
			: strtr($template, ['%s' => $description, '%d' => (string)$days]);

		return $this->message !== '' ? $title . ' (' . self::escape($this->message) . ')' : $title;
	}

	/**
	 * Escapes text of the Frenet API as OpenCart escapes request data, since core templates print rate names as HTML.
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	private static function escape(string $text): string {
		return htmlspecialchars($text, ENT_COMPAT, 'UTF-8');
	}
}
