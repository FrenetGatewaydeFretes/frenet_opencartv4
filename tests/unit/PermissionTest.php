<?php
declare(strict_types=1);

namespace Frenet\Tests;

use Frenet\Permission;
use Opencart\System\Library\DB;
use PHPUnit\Framework\TestCase;

final class PermissionTest extends TestCase {
	private const ROUTE = 'extension/opencartfrenetv4/total/frenet';

	public function testRemovesTheRouteFromTheAccessAndModifyListsOfEveryGroup(): void {
		$db = new DB([[
			['user_group_id' => '1', 'permission' => json_encode(['access' => ['catalog/product', self::ROUTE], 'modify' => [self::ROUTE, 'catalog/product']])],
			['user_group_id' => '10', 'permission' => json_encode(['access' => [self::ROUTE]])]
		]]);

		(new Permission($db, 'oc_'))->remove(self::ROUTE);

		self::assertSame([
			'SELECT `user_group_id`, `permission` FROM `oc_user_group`',
			"UPDATE `oc_user_group` SET `permission` = '" . addslashes((string)json_encode(['access' => ['catalog/product'], 'modify' => ['catalog/product']])) . "' WHERE `user_group_id` = '1'",
			"UPDATE `oc_user_group` SET `permission` = '" . addslashes((string)json_encode(['access' => []])) . "' WHERE `user_group_id` = '10'"
		], $db->queries);
	}

	public function testLeavesUntouchedTheGroupsWithoutTheRouteOrWithoutTheLists(): void {
		$db = new DB([[
			['user_group_id' => '1', 'permission' => json_encode(['access' => ['catalog/product']])],
			['user_group_id' => '2', 'permission' => ''],
			['user_group_id' => '3', 'permission' => 'null'],
			['user_group_id' => '4', 'permission' => json_encode(['access' => 'catalog/product'])],
			['permission' => json_encode(['access' => [self::ROUTE]])]
		]]);

		(new Permission($db, 'oc_'))->remove(self::ROUTE);

		self::assertCount(1, $db->queries);
	}
}
