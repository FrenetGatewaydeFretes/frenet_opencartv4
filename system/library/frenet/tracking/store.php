<?php
namespace Frenet\Tracking;

use Frenet\Tracking;
use Opencart\System\Library\DB;
use Throwable;

/**
 * Keeps the tracking code and link of each order in a table of its own, apart from the order table of the core.
 */
final class Store {
	/**
	 * @var string
	 */
	public const TABLE = 'frenet_order';

	public function __construct(private DB $db, private string $prefix) {}

	/**
	 * Creates the table of the tracking code and link of the orders, keeping the rows it already has.
	 *
	 * @param DB     $db
	 * @param string $prefix
	 *
	 * @return void
	 */
	public static function createTable(DB $db, string $prefix): void {
		$db->query(
			"CREATE TABLE IF NOT EXISTS `" . $prefix . self::TABLE . "` (`order_id` INT(11) NOT NULL, `"
				. Tracking::CODE . "` VARCHAR(" . Tracking::CODE_MAX_LENGTH . ") NOT NULL, `"
				. Tracking::URL . "` VARCHAR(" . Tracking::URL_MAX_LENGTH . ") NOT NULL DEFAULT '',"
				. " `date_modified` DATETIME NOT NULL, PRIMARY KEY (`order_id`)) ENGINE=InnoDB"
		);
	}

	/**
	 * Removes the table of the tracking code and link of the orders.
	 *
	 * @param DB     $db
	 * @param string $prefix
	 *
	 * @return void
	 */
	public static function dropTable(DB $db, string $prefix): void {
		$db->query("DROP TABLE IF EXISTS `" . $prefix . self::TABLE . "`");
	}

	/**
	 * Saved code and link of the order, empty without a code; creates the table when an update runs before the admin.
	 *
	 * @param int $order_id
	 *
	 * @throws Throwable
	 *
	 * @return array<string, string>
	 */
	public function find(int $order_id): array {
		if ($order_id < 1) {
			return [];
		}

		try {
			$row = $this->read($order_id);
		} catch (Throwable $exception) {
			$this->createAfter($exception);

			$row = $this->read($order_id);
		}

		$code = is_scalar($row[Tracking::CODE] ?? null) ? (string)$row[Tracking::CODE] : '';

		if ($code === '') {
			return [];
		}

		return [
			Tracking::CODE => $code,
			Tracking::URL  => is_scalar($row[Tracking::URL] ?? null) ? (string)$row[Tracking::URL] : ''
		];
	}

	/**
	 * Saves the code and link of the order, or removes both when the code is empty.
	 *
	 * @param int    $order_id
	 * @param string $code
	 * @param string $url
	 *
	 * @throws Throwable
	 *
	 * @return void
	 */
	public function save(int $order_id, string $code, string $url): void {
		try {
			$this->write($order_id, $code, $url);
		} catch (Throwable $exception) {
			$this->createAfter($exception);
			$this->write($order_id, $code, $url);
		}
	}

	/**
	 * Row of the order in the table, empty when the order has none.
	 *
	 * @param int $order_id
	 *
	 * @return array<mixed>
	 */
	private function read(int $order_id): array {
		$result = $this->db->query(
			"SELECT `" . Tracking::CODE . "`, `" . Tracking::URL . "` FROM " . $this->getTable()
				. " WHERE `order_id` = '" . $order_id . "'"
		);

		return is_object($result) && isset($result->row) && is_array($result->row) ? $result->row : [];
	}

	/**
	 * Writes the code and link of the order, or deletes its row when the code is empty.
	 *
	 * @param int    $order_id
	 * @param string $code
	 * @param string $url
	 *
	 * @return void
	 */
	private function write(int $order_id, string $code, string $url): void {
		if ($code === '') {
			$this->db->query("DELETE FROM " . $this->getTable() . " WHERE `order_id` = '" . $order_id . "'");

			return;
		}

		$values = "`" . Tracking::CODE . "` = '" . $this->db->escape($code) . "', `"
			. Tracking::URL . "` = '" . $this->db->escape($url) . "', `date_modified` = NOW()";

		$this->db->query(
			"INSERT INTO " . $this->getTable() . " SET `order_id` = '" . $order_id . "', " . $values
				. " ON DUPLICATE KEY UPDATE " . $values
		);
	}

	/**
	 * Creates the table after a failed query, throwing the failure of the query when the table cannot be created.
	 *
	 * @param Throwable $exception
	 *
	 * @throws Throwable
	 *
	 * @return void
	 */
	private function createAfter(Throwable $exception): void {
		try {
			self::createTable($this->db, $this->prefix);
		} catch (Throwable) {
			throw $exception;
		}
	}

	/**
	 * Quoted name of the table, with the prefix of the store.
	 *
	 * @return string
	 */
	private function getTable(): string {
		return '`' . $this->prefix . self::TABLE . '`';
	}
}
