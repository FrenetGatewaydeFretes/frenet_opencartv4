<?php
namespace Frenet;

use Opencart\System\Library\DB;

/**
 * User group permissions, removed without the core model, which fails on a group without the list up to 4.0.2.2.
 */
final class Permission {
	/**
	 * @var array<int, string>
	 */
	private const TYPES = ['access', 'modify'];

	public function __construct(private DB $db, private string $prefix) {}

	/**
	 * Removes a route from the access and modify permissions of every user group, keeping the other routes as they are.
	 *
	 * @param string $route
	 *
	 * @return void
	 */
	public function remove(string $route): void {
		$result = $this->db->query("SELECT `user_group_id`, `permission` FROM `" . $this->prefix . "user_group`");
		$rows = is_object($result) && isset($result->rows) && is_array($result->rows) ? $result->rows : [];

		foreach ($rows as $row) {
			if (!is_array($row) || !is_numeric($row['user_group_id'] ?? null)) {
				continue;
			}

			$permission = is_string($row['permission'] ?? null) ? json_decode($row['permission'], true) : null;

			if (!is_array($permission)) {
				continue;
			}

			$changed = false;

			foreach (self::TYPES as $type) {
				if (
					isset($permission[$type])
					&& is_array($permission[$type])
					&& in_array($route, $permission[$type], true)
				) {
					$permission[$type] = array_values(
						array_filter($permission[$type], static fn (mixed $granted): bool => $granted !== $route)
					);
					$changed = true;
				}
			}

			if ($changed) {
				$this->db->query(
					"UPDATE `" . $this->prefix . "user_group` SET `permission` = '"
						. $this->db->escape((string)json_encode($permission)) . "'"
						. " WHERE `user_group_id` = '" . (int)$row['user_group_id'] . "'"
				);
			}
		}
	}
}
