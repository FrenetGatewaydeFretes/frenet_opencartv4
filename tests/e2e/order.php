<?php
use Opencart\System\Engine\Action;
use Opencart\System\Engine\Autoloader;
use Opencart\System\Engine\Config;
use Opencart\System\Engine\Event;
use Opencart\System\Engine\Factory;
use Opencart\System\Engine\Loader;
use Opencart\System\Engine\Registry;
use Opencart\System\Library\Cache;
use Opencart\System\Library\DB;
use Opencart\System\Library\Request;

$admin = ($_GET['app'] ?? '') === 'admin';
$application = $admin ? 'Admin' : 'Catalog';

require __DIR__ . ($admin ? '/admin/config.php' : '/config.php');

defined('APPLICATION') || define('APPLICATION', $application);

require_once DIR_SYSTEM . 'helper/general.php';

foreach (['helper/utf8.php', 'helper/validation.php'] as $helper) {
	if (is_file(DIR_SYSTEM . $helper)) {
		require_once DIR_SYSTEM . $helper;
	}
}

require_once DIR_SYSTEM . 'engine/autoloader.php';
require_once DIR_SYSTEM . 'engine/config.php';

$autoloader = new Autoloader();
$autoloader->register('Opencart\\' . $application, DIR_APPLICATION);
$autoloader->register('Opencart\Extension', DIR_EXTENSION);
$autoloader->register('Opencart\System', DIR_SYSTEM);
$autoloader->register('Opencart\\' . $application . '\Controller\Extension\Opencartfrenetv4', DIR_EXTENSION . 'opencartfrenetv4/' . strtolower($application) . '/controller/');
$autoloader->register('Opencart\\' . $application . '\Model\Extension\Opencartfrenetv4', DIR_EXTENSION . 'opencartfrenetv4/' . strtolower($application) . '/model/');

spl_autoload_register([$autoloader, 'load']);

$registry = new Registry();
$registry->set('autoloader', $autoloader);

$config = new Config();
$config->addPath(DIR_CONFIG);
$config->load('default');
$config->load(strtolower($application));
$config->set('application', $application);
$registry->set('config', $config);

$db = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, (string)DB_PORT);
$registry->set('db', $db);

foreach ($db->query("SELECT `key`, `value`, `serialized` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0'")->rows as $setting) {
	$config->set($setting['key'], $setting['serialized'] ? json_decode($setting['value'], true) : $setting['value']);
}

$config->set('config_store_id', 0);

$event = new Event($registry);
$registry->set('event', $event);
$registry->set('request', new Request());
$registry->set('cache', new Cache($config->get('cache_engine'), (int)$config->get('cache_expire')));

if (class_exists(Factory::class)) {
	$registry->set('factory', new Factory($registry));
}

$loader = new Loader($registry);
$registry->set('load', $loader);

header('Content-Type: application/json');

$action = (string)($_GET['action'] ?? 'order');
$order_id = (int)($_GET['order_id'] ?? 0);

if ($action === 'find') {
	$row = $db->query("SELECT MAX(`order_id`) AS `order_id` FROM `" . DB_PREFIX . "order` WHERE `email` = '" . $db->escape((string)($_GET['email'] ?? '')) . "' AND `order_status_id` > 0")->row;

	echo json_encode(['order_id' => (int)($row['order_id'] ?? 0)]);

	exit;
}

if ($action === 'affiliate') {
	$db->query("UPDATE `" . DB_PREFIX . "order` SET `tracking` = '" . $db->escape((string)($_GET['tracking'] ?? '')) . "' WHERE `order_id` = '" . $order_id . "'");

	echo json_encode(['order_id' => $order_id]);

	exit;
}

if ($action === 'shipping') {
	$columns = array_column($db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "order` WHERE `Field` IN ('shipping_method', 'shipping_code')")->rows, 'Field');
	$row = $db->query("SELECT `" . implode('`, `', $columns) . "` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row;

	if (isset($_GET['set'])) {
		$values = json_decode((string)$_GET['set'], true);
		$set = [];

		foreach ($columns as $column) {
			$set[] = "`" . $column . "` = '" . $db->escape((string)($values[$column] ?? '')) . "'";
		}

		$db->query("UPDATE `" . DB_PREFIX . "order` SET " . implode(', ', $set) . " WHERE `order_id` = '" . $order_id . "'");
	}

	echo json_encode($row);

	exit;
}

if ($action === 'user') {
	$name = (string)preg_replace('/[^a-z0-9-]/', '', (string)($_GET['name'] ?? ''));
	$permission = ['access' => ['sale/order'], 'modify' => []];

	if (!empty($_GET['modify'])) {
		$permission['modify'] = ['sale/order'];
	}

	$db->query("INSERT INTO `" . DB_PREFIX . "user_group` SET `name` = '" . $name . "', `permission` = '" . $db->escape((string)json_encode($permission)) . "'");

	$values = ['user_group_id' => (string)$db->getLastId(), 'username' => $name, 'password' => password_hash($name, PASSWORD_DEFAULT), 'firstname' => 'E2E', 'lastname' => $name, 'email' => $name . '@example.com', 'status' => '1'];
	$set = ["`date_added` = NOW()"];

	foreach ($db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "user`")->rows as $column) {
		if (isset($values[$column['Field']])) {
			$set[] = "`" . $column['Field'] . "` = '" . $db->escape($values[$column['Field']]) . "'";
		} elseif ($column['Null'] === 'NO' && $column['Default'] === null && $column['Extra'] === '' && !in_array($column['Field'], ['date_added'], true)) {
			$set[] = "`" . $column['Field'] . "` = ''";
		}
	}

	$db->query("INSERT INTO `" . DB_PREFIX . "user` SET " . implode(', ', $set));

	echo json_encode(['username' => $name]);

	exit;
}

if ($action === 'fraud') {
	$processing = (int)((array)$config->get('config_processing_status'))[0];
	$denied = (int)$db->query("SELECT `order_status_id` FROM `" . DB_PREFIX . "order_status` WHERE `order_status_id` <> '" . $processing . "' ORDER BY `order_status_id` DESC LIMIT 1")->row['order_status_id'];
	$ip = $db->escape((string)$db->query("SELECT `ip` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row['ip']);

	$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "fraud_ip` (`ip` varchar(40) NOT NULL, `date_added` datetime NOT NULL, PRIMARY KEY (`ip`))");
	$db->query("INSERT IGNORE INTO `" . DB_PREFIX . "fraud_ip` SET `ip` = '" . $ip . "', `date_added` = NOW()");
	$db->query("INSERT INTO `" . DB_PREFIX . "extension` SET `extension` = 'opencart', `type` = 'fraud', `code` = 'ip'");
	$db->query("INSERT INTO `" . DB_PREFIX . "setting` (`store_id`, `code`, `key`, `value`, `serialized`) VALUES (0, 'fraud_ip', 'fraud_ip_status', '1', 0), (0, 'fraud_ip', 'fraud_ip_order_status_id', '" . $denied . "', 0)");
	$db->query("UPDATE `" . DB_PREFIX . "order` SET `order_status_id` = '" . $processing . "' WHERE `order_id` = '" . $order_id . "'");

	echo json_encode(['processing' => $processing, 'denied' => $denied, 'ip' => $ip]);

	exit;
}

if ($action === 'fraud_off') {
	$db->query("DELETE FROM `" . DB_PREFIX . "extension` WHERE `type` = 'fraud' AND `code` = 'ip'");
	$db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `code` = 'fraud_ip'");
	$db->query("DELETE FROM `" . DB_PREFIX . "fraud_ip`");

	echo json_encode(['fraud' => false]);

	exit;
}

foreach ($db->query("SELECT * FROM `" . DB_PREFIX . "event` WHERE `status` = '1' ORDER BY `sort_order` ASC")->rows as $row) {
	$prefix = strtolower($application) . '/';

	if (str_starts_with($row['trigger'], $prefix)) {
		$event->register(substr($row['trigger'], strlen($prefix)), new Action($row['action']), (int)$row['sort_order']);
	}
}

$model = $admin ? 'sale/order' : 'checkout/order';

$loader->model($model);

$order = $registry->get('model_' . str_replace('/', '_', $model))->getOrder($order_id);
$table = (bool)$db->query("SHOW TABLES LIKE '" . DB_PREFIX . "frenet_order'")->num_rows;
$history = $db->query("SELECT `order_status_id`, `notify`, `comment` FROM `" . DB_PREFIX . "order_history` WHERE `order_id` = '" . $order_id . "' ORDER BY `order_history_id` DESC LIMIT 1")->row;

echo json_encode([
	'order'              => is_array($order) && $order ? array_intersect_key($order, array_flip(['order_id', 'order_status_id', 'shipping_method', 'shipping_code', 'tracking', 'frenet_tracking_code', 'frenet_tracking_url'])) : $order,
	'keys'               => is_array($order) ? array_values(array_intersect(array_keys($order), ['frenet_tracking_code', 'frenet_tracking_url'])) : [],
	'last_history'       => $history,
	'affiliate_tracking' => $db->query("SELECT `tracking` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row['tracking'] ?? null,
	'table'              => $table,
	'row'                => $table && $db->query("SELECT 1 FROM `" . DB_PREFIX . "frenet_order` WHERE `order_id` = '" . $order_id . "'")->num_rows,
	'tracking_events'    => (int)$db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "event` WHERE `code` LIKE 'frenet\\_tracking\\_%'")->row['total']
]);
