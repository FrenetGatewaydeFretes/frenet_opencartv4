#!/usr/bin/env bash
set -euo pipefail

if [ $# -lt 3 ] || [ $# -gt 4 ]; then
	echo "Usage: $0 <opencart-version> <php-version> <opencartfrenetv4.ocmod.zip> [<previous.ocmod.zip>]" >&2
	exit 2
fi

OC_VERSION=$1
export PHP_VERSION=$2
PACKAGE=$(realpath "$3")
PREVIOUS_SOURCE=$([ $# -eq 4 ] && realpath "$4" || true)
MODE=$([ -n "$PREVIOUS_SOURCE" ] && echo upgrade || echo install)
DIR=$(cd "$(dirname "$0")" && pwd)
WORK="$DIR/.work"
ARTIFACTS="$WORK/artifacts/$OC_VERSION-php$PHP_VERSION-$MODE"
PREVIOUS_PACKAGE=$([ "$MODE" = upgrade ] && echo "$WORK/previous/opencartfrenetv4.ocmod.zip" || true)
PLAYWRIGHT_VERSION=$(sed -n 's/.*"@playwright\/test": "\([^"]*\)".*/\1/p' "$DIR/package.json")
export E2E_PORT=${E2E_PORT:-8080}
export OPENCART_ZIP="$WORK/opencart/opencart-$OC_VERSION.zip"
BASE_URL="http://localhost:$E2E_PORT/"
TOKEN=$([ "$MODE" = upgrade ] && echo e2e-token || echo single-service)

dc() {
	docker compose -f "$DIR/compose.yml" "$@"
}

sql() {
	dc exec -T db mariadb -uopencart -popencart opencart -N -e "$1"
}

has_column() {
	[ "$(sql "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'opencart' AND TABLE_NAME = '$1' AND COLUMN_NAME = '$2'")" = 1 ]
}

fill_nulls() {
	local columns

	columns=$(sql "SELECT GROUP_CONCAT(CONCAT('\`', COLUMN_NAME, '\` = COALESCE(\`', COLUMN_NAME, '\`, ', IF(DATA_TYPE IN ('char', 'varchar', 'text', 'mediumtext'), '\'\'', '0'), ')')) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'opencart' AND TABLE_NAME = '$1' AND IS_NULLABLE = 'YES' AND DATA_TYPE IN ('char', 'varchar', 'text', 'mediumtext', 'tinyint', 'smallint', 'int', 'decimal')")
	[ "$columns" = NULL ] || sql "UPDATE $1 SET $columns"
}

store_log() {
	dc exec -T web sh -c 'cat "$(php -r "require \"/var/www/html/config.php\"; echo DIR_LOGS;")$1" 2>/dev/null' sh "$1"
}

add_product() {
	sql "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';
		CREATE TEMPORARY TABLE e2e_product AS SELECT * FROM oc_product WHERE product_id = 40;
		UPDATE e2e_product SET product_id = $1, model = '$2', price = $3, shipping = $4, quantity = 100, minimum = 1, subtract = 0, status = 1,
			weight = $5, weight_class_id = (SELECT weight_class_id FROM oc_weight_class_description WHERE unit = '$6' LIMIT 1),
			length = $7, height = $8, width = $9, length_class_id = (SELECT length_class_id FROM oc_length_class_description WHERE unit = '${10}' LIMIT 1);
		INSERT INTO oc_product SELECT * FROM e2e_product;
		CREATE TEMPORARY TABLE e2e_description AS SELECT * FROM oc_product_description WHERE product_id = 40;
		UPDATE e2e_description SET product_id = $1, name = '$2';
		INSERT INTO oc_product_description SELECT * FROM e2e_description;
		INSERT INTO oc_product_to_store (product_id, store_id) VALUES ($1, 0);"
}

add_products() {
	add_product 1001 'Camiseta azul' 100 1 300 g 30 2 20 cm
	add_product 1002 'E-book' 50 0 0 kg 0 0 0 cm
	add_product 1003 'E2E-LB-IN' 30 1 2 lb 8 4 6 in
	add_product 1004 'E2E-OZ-MM' 20 1 16 oz 200 50 120 mm
	add_product 1005 'E2E-SEM-MEDIDAS' 10 1 0 kg 0 0 0 cm
	add_product 1007 'E2E-SEM-CLASSE' 40 1 2 kg 30 2 20 cm
	sql "UPDATE oc_product SET weight_class_id = 0, length_class_id = 0 WHERE product_id = 1007"

	if [ "$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'opencart' AND TABLE_NAME = 'oc_product_code'")" = 1 ]; then
		sql "INSERT INTO oc_product_code (product_id, code, value) VALUES (1001, 'SKU', 'CAM-AZ-M')"
	else
		sql "UPDATE oc_product SET sku = 'CAM-AZ-M' WHERE product_id = 1001"
	fi

	if [ "$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'opencart' AND TABLE_NAME = 'oc_product_special'")" = 1 ]; then
		sql "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'; INSERT INTO oc_product_special SET product_id = 1001, customer_group_id = 1, priority = 1, price = 90, date_start = '0000-00-00', date_end = '0000-00-00'"
	else
		sql "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'; INSERT INTO oc_product_discount SET product_id = 1001, customer_group_id = 1, quantity = 1, priority = 1, price = 90, type = 'F', special = 1, date_start = '0000-00-00', date_end = '0000-00-00'"
	fi

	sql "INSERT INTO oc_product_to_category (product_id, category_id) VALUES (1001, 20), (1001, 24);
		INSERT INTO oc_coupon SET name = 'Frenet 10%', code = 'FRENET10', type = 'P', discount = 10, logged = 0, shipping = 0, total = 0, date_start = '2020-01-01', date_end = '2099-12-31', uses_total = 100, uses_customer = 100, status = 1, date_added = NOW()"
}

add_bank_transfer() {
	sql "INSERT INTO oc_extension SET extension = 'opencart', type = 'payment', code = 'bank_transfer';
		INSERT INTO oc_setting (store_id, code, \`key\`, value, serialized) VALUES
		(0, 'payment_bank_transfer', 'payment_bank_transfer_bank_1', 'E2E bank', 0),
		(0, 'payment_bank_transfer', 'payment_bank_transfer_order_status_id', '1', 0),
		(0, 'payment_bank_transfer', 'payment_bank_transfer_geo_zone_id', '0', 0),
		(0, 'payment_bank_transfer', 'payment_bank_transfer_status', '1', 0),
		(0, 'payment_bank_transfer', 'payment_bank_transfer_sort_order', '2', 0)"
}

total_permissions() {
	sql "SELECT COUNT(*) FROM oc_user_group WHERE JSON_SEARCH(permission, 'one', 'extension/opencartfrenetv4/total/frenet', NULL, '\$.$1') IS NOT NULL"
}

check_total_install() {
	[ "$(sql "SELECT CONCAT(extension, ' ', code) FROM oc_extension WHERE type = 'total' AND code = 'frenet'")" = 'opencartfrenetv4 frenet' ] || fail "the Frenet total was not installed once"
	[ "$(sql "SELECT value FROM oc_setting WHERE \`key\` = 'total_frenet_status'")" = 1 ] || fail "the Frenet total is not enabled"
	[ "$(sql "SELECT value FROM oc_setting WHERE \`key\` = 'total_frenet_sort_order'")" = "$(sql "SELECT value FROM oc_setting WHERE \`key\` = 'total_shipping_sort_order'")" ] || fail "the Frenet total is not in the position of the shipping total"
	[ "$(total_permissions access)" = 1 ] && [ "$(total_permissions modify)" = 1 ] || fail "the admin group did not get the permissions of the Frenet total"
}

set_setting() {
	sql "DELETE FROM oc_setting WHERE \`key\` = 'shipping_frenet_$1'; INSERT INTO oc_setting (store_id, code, \`key\`, value, serialized) VALUES (0, 'shipping_frenet', 'shipping_frenet_$1', '$2', 0)"
}

clear_quote_cache() {
	dc exec -T web sh -c 'rm -f "$(php -r "require \"/var/www/html/config.php\"; echo DIR_CACHE;")"cache.frenet.quote.*'
}

last_order() {
	sql "SELECT MAX(order_id) FROM oc_order WHERE order_status_id > 0"
}

check_simulator_install() {
	local separator

	separator=$([[ $OC_VERSION == 4.0.0.* || $OC_VERSION == 4.0.1.* ]] && echo '|' || echo '.')
	[ "$(sql "SELECT CONCAT(\`trigger\`, ' ', action, ' ', status) FROM oc_event WHERE code = 'frenet_simulator'")" = "catalog/view/product/product/after extension/opencartfrenetv4/shipping/frenet${separator}addSimulator 1" ] \
		|| fail "the simulator event is $(sql "SELECT CONCAT(\`trigger\`, ' ', action, ' ', status) FROM oc_event WHERE code = 'frenet_simulator'")"
	[ "$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'opencart' AND TABLE_NAME = 'oc_frenet_simulator_limit'")" = 1 ] || fail "the table of the simulator limit was not created"
	check_tracking_install
}

check_tracking_install() {
	local separator model expected events

	separator=$([[ $OC_VERSION == 4.0.0.* || $OC_VERSION == 4.0.1.* ]] && echo '|' || echo '.')
	model=$([[ $OC_VERSION == 4.0.* ]] && echo '/' || echo '.')
	expected=$(printf '%s\n' \
		"frenet_tracking_account catalog/view/account/order_info/after addTrackingInfo" \
		"frenet_tracking_admin_delete admin/model/sale/order${model}deleteOrder/after deleteTracking" \
		"frenet_tracking_admin_history admin/controller/sale/order${separator}call/before restoreTrackingLink" \
		"frenet_tracking_admin_order admin/model/sale/order${model}getOrder/after addTrackingToOrder" \
		"frenet_tracking_admin_panel admin/view/sale/order_info/after addTrackingPanel" \
		"frenet_tracking_admin_save admin/controller/sale/order${separator}history/after saveTracking" \
		"frenet_tracking_delete catalog/model/checkout/order${model}deleteOrder/after deleteTracking" \
		"frenet_tracking_order catalog/model/checkout/order${model}getOrder/after addTrackingToOrder")
	events=$(sql "SELECT CONCAT(code, ' ', \`trigger\`, ' ', REPLACE(action, 'extension/opencartfrenetv4/shipping/frenet${separator}', ''), IF(status = 1, '', ' disabled')) FROM oc_event WHERE code LIKE 'frenet\\_tracking\\_%' ORDER BY code")
	[ "$events" = "${expected%$'\n'}" ] || fail "the tracking events are: $(tr '\n' ';' <<< "$events")"
	[ "$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'opencart' AND TABLE_NAME = 'oc_frenet_order'")" = 1 ] || fail "the tracking table was not created"
}

keep_results() {
	mkdir -p "$ARTIFACTS/shots"
	find "$DIR/test-results" -type f \( -name '*.png' -o -name '*.json' \) -exec cp {} "$ARTIFACTS/shots/" \; 2> /dev/null || true
}

playwright() {
	if command -v npx > /dev/null && [ -d node_modules/@playwright/test ]; then
		BASE_URL="$BASE_URL" E2E_MODE="$MODE" E2E_SCENARIO="${E2E_SCENARIO:-}" FRENET_PACKAGE="$PACKAGE" FRENET_PREVIOUS_PACKAGE="$PREVIOUS_PACKAGE" npx playwright test --grep "$1"
	else
		docker run --rm --network host --ipc host -u "$(id -u):$(id -g)" -e HOME=/tmp -e BASE_URL="$BASE_URL" -e E2E_MODE="$MODE" -e E2E_SCENARIO="${E2E_SCENARIO:-}" \
			-e FRENET_PACKAGE=/package/opencartfrenetv4.ocmod.zip -v "$PACKAGE":/package/opencartfrenetv4.ocmod.zip:ro \
			${PREVIOUS_PACKAGE:+-e FRENET_PREVIOUS_PACKAGE=/previous/opencartfrenetv4.ocmod.zip -v "$PREVIOUS_PACKAGE":/previous/opencartfrenetv4.ocmod.zip:ro} \
			-v "$DIR":/e2e -w /e2e "mcr.microsoft.com/playwright:v$PLAYWRIGHT_VERSION-noble" sh -c "npm ci --no-audit --no-fund --silent && npx playwright test --grep '$1'"
	fi

	keep_results
}

collect() {
	local status=$?

	mkdir -p "$ARTIFACTS"
	dc logs --no-color > "$ARTIFACTS/compose.log" 2>&1 || true
	{ store_log error.log; store_log frenet.log; } > "$ARTIFACTS/opencart.log" 2>&1 || true
	cp "$WORK/log/requests.jsonl" "$ARTIFACTS/mock-requests.jsonl" 2>/dev/null || true
	keep_results
	[ -d "$DIR/test-results" ] && cp -r "$DIR/test-results" "$ARTIFACTS/" || true
	[ "${E2E_KEEP:-0}" = 1 ] || dc down -v --remove-orphans > /dev/null 2>&1 || true
	exit $status
}

fail() {
	echo "FAIL: $*" >&2
	exit 1
}

[ "$(basename "$PACKAGE")" = opencartfrenetv4.ocmod.zip ] || fail "the package must be named opencartfrenetv4.ocmod.zip: OpenCart 4 installs it in a folder with the name of the file"

mkdir -p "$WORK/opencart" "$WORK/tls" "$WORK/log" "$WORK/previous"
rm -rf "$ARTIFACTS" "$DIR/test-results"
[ "$MODE" = upgrade ] && cp "$PREVIOUS_SOURCE" "$PREVIOUS_PACKAGE"

if [ ! -s "$OPENCART_ZIP" ]; then
	curl -fsSL --retry 3 --retry-delay 5 -o "$OPENCART_ZIP.part" "https://github.com/opencart/opencart/releases/download/$OC_VERSION/opencart-$OC_VERSION.zip"
	mv "$OPENCART_ZIP.part" "$OPENCART_ZIP"
fi

(
	cd "$WORK/tls"
	openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj '/CN=Frenet E2E CA' -addext 'basicConstraints=critical,CA:TRUE' -keyout ca.key -out ca.pem 2> /dev/null
	openssl req -newkey rsa:2048 -nodes -subj '/CN=api.frenet.com.br' -keyout server.key -out server.csr 2> /dev/null
	printf 'subjectAltName=DNS:api.frenet.com.br\nbasicConstraints=CA:FALSE\nextendedKeyUsage=serverAuth\n' > server.ext
	openssl x509 -req -in server.csr -CA ca.pem -CAkey ca.key -CAcreateserial -days 2 -extfile server.ext -out server.pem 2> /dev/null
	chmod 644 server.key
)

: > "$WORK/log/requests.jsonl"
chmod 666 "$WORK/log/requests.jsonl"

dc down -v --remove-orphans > /dev/null 2>&1 || true
trap collect EXIT
dc up -d --build --quiet-pull

echo "Installing OpenCart $OC_VERSION on PHP $PHP_VERSION"
dc exec -T web update-ca-certificates > /dev/null
dc exec -T web sh -euc '
	rm -rf /tmp/oc && mkdir /tmp/oc && cd /tmp/oc && unzip -q /opencart.zip
	upload=$(dirname "$(find . -maxdepth 4 -path "*/upload/index.php" | head -1)")
	cp -a "$upload/." /var/www/html/
	cd /var/www/html
	[ -f config.php ] || cp config-dist.php config.php
	[ -f admin/config.php ] || cp admin/config-dist.php admin/config.php
	chown -R www-data:www-data /var/www/html
	rm -rf /tmp/oc
'
install_fields='db_driver=mysqli&db_hostname=db&db_username=opencart&db_password=opencart&db_database=opencart&db_port=3306&db_prefix=oc_&username=admin&password=admin&email=e2e%40example.com'

if [ "$OC_VERSION" = 4.0.0.0 ]; then
	next=$(curl -s -o /dev/null -w '%{redirect_url}' -X POST "${BASE_URL}install/index.php?route=install/step_3&language=en-gb" --data "$install_fields")
	[[ $next == *install/step_4* ]] || fail "the web installer of OpenCart $OC_VERSION did not finish"
else
	dc exec -T -u www-data web php /var/www/html/install/cli_install.php install \
		--db_driver mysqli --db_hostname db --db_username opencart --db_password opencart --db_database opencart \
		--db_port 3306 --db_prefix oc_ --username admin --password admin --email e2e@example.com --http_server "$BASE_URL" | tail -1
fi

dc exec -T web rm -rf /var/www/html/install
dc cp "$DIR/order.php" web:/var/www/html/frenet-e2e-order.php
dc exec -T web chown www-data:www-data /var/www/html/frenet-e2e-order.php
dc exec -T web php -r '$h = curl_init("https://api.frenet.com.br/mock/status/200"); curl_setopt($h, CURLOPT_RETURNTRANSFER, true); curl_exec($h); exit(curl_getinfo($h, CURLINFO_RESPONSE_CODE) === 200 ? 0 : 1);' \
	|| fail "the store cannot reach the Frenet mock over HTTPS"

echo "Adding a customer in Rio de Janeiro, cash on delivery, checkout without terms (4.0.0.0 asks for a missing page) and the Frenet settings ($MODE)"
sql "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';
	INSERT INTO oc_customer SET customer_group_id = 1, store_id = 0, language_id = 1, firstname = 'Teste', lastname = 'Frenet', email = 'e2e@example.com', telephone = '21999999999', password = MD5('e2e-password'), status = 1, date_added = NOW();
	INSERT INTO oc_address SET customer_id = LAST_INSERT_ID(), firstname = 'Teste', lastname = 'Frenet', address_1 = 'Avenida Rio Branco, 1', city = 'Rio de Janeiro', postcode = '20040-020', country_id = 30, zone_id = (SELECT zone_id FROM oc_zone WHERE country_id = 30 AND code = 'RJ');
	INSERT INTO oc_extension SET extension = 'opencart', type = 'payment', code = 'cod';
	UPDATE oc_setting SET value = '0' WHERE \`key\` = 'config_checkout_id';
	INSERT INTO oc_setting (store_id, code, \`key\`, value, serialized) VALUES
		(0, 'payment_cod', 'payment_cod_status', '1', 0),
		(0, 'payment_cod', 'payment_cod_order_status_id', '1', 0),
		(0, 'payment_cod', 'payment_cod_geo_zone_id', '0', 0),
		(0, 'payment_cod', 'payment_cod_sort_order', '1', 0),
		(0, 'shipping_frenet', 'shipping_frenet_status', '1', 0),
		(0, 'shipping_frenet', 'shipping_frenet_postcode', '01310-100', 0),
		(0, 'shipping_frenet', 'shipping_frenet_sort_order', '1', 0);"
sql "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';
	INSERT INTO oc_geo_zone SET geo_zone_id = 901, name = 'Brasil E2E', description = 'Brasil E2E';
	INSERT INTO oc_zone_to_geo_zone SET geo_zone_id = 901, country_id = 30, zone_id = 0;
	INSERT INTO oc_geo_zone SET geo_zone_id = 902, name = 'Sao Paulo E2E', description = 'Sao Paulo E2E';
	INSERT INTO oc_zone_to_geo_zone SET geo_zone_id = 902, country_id = 30, zone_id = (SELECT zone_id FROM oc_zone WHERE country_id = 30 AND code = 'SP');
	INSERT INTO oc_tax_rate SET tax_rate_id = 901, geo_zone_id = 901, name = 'Imposto E2E', rate = 10, type = 'P';
	INSERT INTO oc_tax_rate_to_customer_group SET tax_rate_id = 901, customer_group_id = 1;
	INSERT INTO oc_tax_class SET tax_class_id = 901, title = 'Frenet E2E', description = 'Frenet E2E';
	INSERT INTO oc_tax_rule SET tax_class_id = 901, tax_rate_id = 901, based = 'shipping', priority = 1;"
fill_nulls oc_customer
fill_nulls oc_address
has_column oc_customer address_id && sql "UPDATE oc_customer c JOIN oc_address a ON a.customer_id = c.customer_id SET c.address_id = a.address_id"
has_column oc_address default && sql "UPDATE oc_address SET \`default\` = 1"

if [ "$MODE" = upgrade ]; then
	sql "INSERT INTO oc_setting (store_id, code, \`key\`, value, serialized) VALUES
		(0, 'shipping_frenet', 'shipping_frenet_contrato_token', '$TOKEN', 0),
		(0, 'shipping_frenet', 'shipping_frenet_contrato_codigo', 'e2e-key', 0),
		(0, 'shipping_frenet', 'shipping_frenet_contrato_senha', 'e2e-password', 0)"
else
	sql "INSERT INTO oc_setting (store_id, code, \`key\`, value, serialized) VALUES (0, 'shipping_frenet', 'shipping_frenet_token', '$TOKEN', 0)"
fi

cd "$DIR"

if [ "$MODE" = upgrade ]; then
	echo "Running Playwright $PLAYWRIGHT_VERSION: version 1.0.0 from Extensions > Installer"
	playwright @legacy
	echo "Copying the new package over extension/opencartfrenetv4, as an update by FTP does"
	dc cp "$PACKAGE" web:/tmp/opencartfrenetv4.ocmod.zip
	dc exec -T web sh -euc 'cd /var/www/html/extension/opencartfrenetv4 && unzip -oq /tmp/opencartfrenetv4.ocmod.zip && chown -R www-data:www-data . && rm /tmp/opencartfrenetv4.ocmod.zip'
	echo "Running Playwright $PLAYWRIGHT_VERSION: checkout, settings and simulator after the update"
	[ "$(sql "SELECT COUNT(*) FROM oc_event WHERE code = 'frenet_simulator' OR code LIKE 'frenet\\_tracking\\_%'")" = 0 ] || fail "the update registered the events before the settings were opened"
	playwright @upgrade
	check_simulator_install
	echo "Running Playwright $PLAYWRIGHT_VERSION: tracking code on the order screen after the update"
	playwright @tracking-upgrade
	[ "$(sql "SELECT CONCAT(frenet_tracking_code, ' ', frenet_tracking_url) FROM oc_frenet_order WHERE order_id = 1")" = 'AA123456789BR https://rastreio.frenet.com.br/COR/AA123456789BR' ] || fail "the tracking of order 1 was not saved after the update"
else
	echo "Running Playwright $PLAYWRIGHT_VERSION: install, settings and checkout"
	playwright @install
	check_simulator_install

	parser=/var/www/html/extension/opencartfrenetv4/system/library/frenet/quote/parser.php

	for scenario in slow status-503 status-401 empty with-errors broken; do
		attempts=$([ "$scenario" = slow ] && echo 2 || echo 3)
		token=$([ "$scenario" = broken ] && echo "$TOKEN" || echo "$scenario")
		echo "Running Playwright $PLAYWRIGHT_VERSION: Frenet block in the scenario $scenario with the token $token (time limit 2 s, $attempts attempt(s))"
		sql "UPDATE oc_setting SET value = '$token' WHERE \`key\` = 'shipping_frenet_token';
			DELETE FROM oc_setting WHERE \`key\` IN ('shipping_frenet_timeout', 'shipping_frenet_attempts', 'shipping_frenet_msg_prazo');
			INSERT INTO oc_setting (store_id, code, \`key\`, value, serialized) VALUES
				(0, 'shipping_frenet', 'shipping_frenet_timeout', '2', 0),
				(0, 'shipping_frenet', 'shipping_frenet_attempts', '$attempts', 0),
				(0, 'shipping_frenet', 'shipping_frenet_msg_prazo', '%s - %d dia(s)', 0)"
		if [ "$scenario" = broken ]; then
			echo "Removing $parser so that the quote fails with an unexpected error"
			dc exec -T web mv "$parser" "$parser.off"
		fi
		E2E_SCENARIO=$scenario playwright @block
		if [ "$scenario" = broken ]; then
			dc exec -T web mv "$parser.off" "$parser"
		fi
	done

	sql "UPDATE oc_setting SET value = '$TOKEN' WHERE \`key\` = 'shipping_frenet_token'"
	frenet_log=$(store_log frenet.log)
	grep -q 'Quote attempt 2/2 failed: .*timed out' <<< "$frenet_log" || fail "frenet.log has no second timed out attempt of the slow quote"
	grep -q 'Quote attempt 3/3 failed: HTTP 503' <<< "$frenet_log" || fail "frenet.log has no third attempt of the quote answered with HTTP 503"
	grep -q 'refused the quote with HTTP 401.*(not retried)' <<< "$frenet_log" || fail "frenet.log does not say that the HTTP 401 was not retried"
	! grep -q 'Quote attempt [0-9]/3 failed: HTTP 401' <<< "$frenet_log" || fail "the quote refused with HTTP 401 was retried"
	grep -q 'Quote returned no service: Nenhuma transportadora disponível' <<< "$frenet_log" || fail "frenet.log does not have the message of the quote without services"
	grep -q 'Services with an error were left out.*Erro: Peso excedido.' <<< "$frenet_log" || fail "frenet.log does not have the Msg of the service with an error"
	grep -qE 'Quote failed: Class "Frenet\\Quote\\Parser" not found \{"exception":"Error","at":"[^"]+/system/library/frenet/api\.php:[0-9]+","request":' <<< "$frenet_log" || fail "frenet.log does not have the unexpected error of the quote with its class, place and request"

	for scenario in repeat failure; do
		token=$([ "$scenario" = failure ] && echo flaky || echo cache-repeat)
		echo "Running Playwright $PLAYWRIGHT_VERSION: quote cache in the scenario $scenario with the token $token (1 attempt)"
		sql "DELETE FROM oc_cart; UPDATE oc_setting SET value = '$token' WHERE \`key\` = 'shipping_frenet_token'; UPDATE oc_setting SET value = '1' WHERE \`key\` = 'shipping_frenet_attempts'"
		dc exec -T mock rm -f /tmp/frenet-mock-flaky
		E2E_SCENARIO=$scenario playwright @cache
	done

	sql "DELETE FROM oc_cart; UPDATE oc_setting SET value = '$TOKEN' WHERE \`key\` = 'shipping_frenet_token'; UPDATE oc_setting SET value = '3' WHERE \`key\` = 'shipping_frenet_attempts'"
	[ "$(grep -c '"token":"cache-repeat"' "$WORK/log/requests.jsonl")" = 1 ] || fail "the repeated quote did not come from the cache: the mock received $(grep -c '"token":"cache-repeat"' "$WORK/log/requests.jsonl") quotes"
	[ "$(grep -c '"token":"flaky"' "$WORK/log/requests.jsonl")" = 2 ] || fail "the quote after a failure was not sent again once and then cached: the mock received $(grep -c '"token":"flaky"' "$WORK/log/requests.jsonl") quotes"
	frenet_log=$(store_log frenet.log)
	[ "$(grep -c 'Quote attempt 1/1 failed: HTTP 503: Mock failing every other quote' <<< "$frenet_log")" = 1 ] || fail "frenet.log does not have exactly one failed quote of the flaky token"

	echo "Adding a shirt on sale, an e-book without shipping, products in lb and inches, in oz and millimetres, without measures and without unit classes, and a 10% coupon"
	add_products

	for scenario in mixed units unknown; do
		echo "Running Playwright $PLAYWRIGHT_VERSION: quote of the $scenario cart"
		sql "DELETE FROM oc_cart"
		E2E_SCENARIO=$scenario playwright @items
	done

	frenet_log=$(store_log frenet.log)
	grep -q 'ERROR Products with a weight or length class the store does not have were converted from the store default class {"products":\[{"product_id":1007,"weight_class_id":0,"converted_from":1},{"product_id":1007,"length_class_id":0,"converted_from":1}\]}' <<< "$frenet_log" \
		|| fail "frenet.log does not name the product without unit classes"

	echo "Running Playwright $PLAYWRIGHT_VERSION: Frenet block with a postcode of 4 digits"
	sql "DELETE FROM oc_cart; UPDATE oc_address SET postcode = '2004'"
	E2E_SCENARIO=postcode playwright @block
	sql "UPDATE oc_address SET postcode = '20040-020'"
	frenet_log=$(store_log frenet.log)
	! grep -q 'SKU and categories could not be read' <<< "$frenet_log" || fail "the SKU and categories of the cart could not be read"

	echo "Running Playwright $PLAYWRIGHT_VERSION: product page simulator with the token simulator, guest and logged in"
	sql "DELETE FROM oc_cart; DELETE FROM oc_frenet_simulator_limit; UPDATE oc_setting SET value = 'simulator' WHERE \`key\` = 'shipping_frenet_token'; UPDATE oc_product SET minimum = 2 WHERE product_id = 1005"
	playwright @simulator-page
	sql "UPDATE oc_product SET minimum = 1 WHERE product_id = 1005"

	echo "Running Playwright $PLAYWRIGHT_VERSION: simulator in kg and cm for a product in lb and inches and for one without unit classes"
	sql "DELETE FROM oc_cart; DELETE FROM oc_frenet_simulator_limit; UPDATE oc_setting SET value = 'simulator-units' WHERE \`key\` = 'shipping_frenet_token'"
	playwright @simulator-units

	echo "Running Playwright $PLAYWRIGHT_VERSION: simulator limited to 3 quotes per IP and minute"
	sql "DELETE FROM oc_cart; DELETE FROM oc_frenet_simulator_limit; DELETE FROM oc_setting WHERE \`key\` = 'shipping_frenet_simulator_limit'; INSERT INTO oc_setting (store_id, code, \`key\`, value, serialized) VALUES (0, 'shipping_frenet', 'shipping_frenet_simulator_limit', '3', 0)"
	playwright @simulator-limit
	[ "$(sql "SELECT COUNT(*) FROM oc_frenet_simulator_limit")" = 1 ] || fail "the simulator limit did not keep one row for the IP"
	[ "$(sql "SELECT COUNT(*) FROM oc_frenet_simulator_limit WHERE CHAR_LENGTH(client) = 64 AND client NOT LIKE '%.%'")" = 1 ] || fail "the simulator limit did not keep the IP as a hash"
	frenet_log=$(store_log frenet.log)
	[ "$(grep -c 'Simulator quote limit reached (3 quotes per 60 seconds): IP .* blocked for [0-9]* seconds' <<< "$frenet_log")" = 1 ] || fail "frenet.log does not have the simulator block exactly once"

	echo "Running Playwright $PLAYWRIGHT_VERSION: simulator turned off"
	sql "DELETE FROM oc_setting WHERE \`key\` = 'shipping_frenet_simulator_limit'"
	playwright @simulator-off
	sql "DELETE FROM oc_setting WHERE \`key\` = 'shipping_frenet_simulator'"

	echo "Running Playwright $PLAYWRIGHT_VERSION: simulator on a variant of the shirt, with another price and weight"
	add_product 1006 'Camiseta variante' 500 1 5 kg 40 10 30 cm
	sql "UPDATE oc_product SET master_id = 1001, variant = '{}', override = '{}' WHERE product_id = 1006; DELETE FROM oc_cart; UPDATE oc_setting SET value = 'simulator-variant' WHERE \`key\` = 'shipping_frenet_token'"
	playwright @simulator-variant
	sql "DELETE FROM oc_cart; UPDATE oc_setting SET value = '$TOKEN' WHERE \`key\` = 'shipping_frenet_token'"

	echo "Running Playwright $PLAYWRIGHT_VERSION: virtual products fee turned on in the settings, which install the Frenet total"
	sql "DELETE FROM oc_cart; UPDATE oc_setting SET value = 'virtual-fee' WHERE \`key\` = 'shipping_frenet_token'"
	add_bank_transfer
	playwright @virtual-fee-settings
	check_total_install

	echo "Running Playwright $PLAYWRIGHT_VERSION: virtual products fee on a cart with the shirt and the e-book"
	sql "DELETE FROM oc_cart"
	playwright @virtual-fee-mixed
	order=$(last_order)
	[ "$(sql "SELECT ROUND(value, 2) FROM oc_order_total WHERE order_id = $order AND code = 'shipping'")" = 25.90 ] || fail "the mixed order did not keep the shipping without the fee"
	[ "$(sql "SELECT CONCAT(title, '=', ROUND(value, 2)) FROM oc_order_total WHERE order_id = $order AND code = 'frenet'")" = 'Order processing fee=4.90' ] || fail "the mixed order did not keep the fee once in its own total"

	echo "Running Playwright $PLAYWRIGHT_VERSION: virtual products fee on a cart with the e-book only"
	sql "DELETE FROM oc_cart"
	playwright @virtual-fee-virtual
	order=$(last_order)
	[ "$(sql "SELECT CONCAT(title, '=', ROUND(value, 2)) FROM oc_order_total WHERE order_id = $order AND code = 'frenet'")" = 'Order processing fee=4.90' ] || fail "the order of the e-book did not keep the fee once"
	[ "$(sql "SELECT COUNT(*) FROM oc_order_total WHERE order_id = $order AND code = 'shipping'")" = 0 ] || fail "the order of the e-book got a shipping total"

	echo "Running Playwright $PLAYWRIGHT_VERSION: virtual products fee with a free shipping coupon and with a discount coupon"
	sql "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'; DELETE FROM oc_cart;
		INSERT INTO oc_coupon SET name = 'Frete gratis', code = 'FRETEGRATIS', type = 'F', discount = 0, logged = 0, shipping = 1, total = 0, date_start = '2020-01-01', date_end = '2099-12-31', uses_total = 100, uses_customer = 100, status = 1, date_added = NOW()"
	playwright @virtual-fee-coupon
	order=$(last_order)
	[ "$(sql "SELECT CONCAT(title, '=', ROUND(value, 2)) FROM oc_order_total WHERE order_id = $order AND code = 'frenet'")" = 'Order processing fee=4.90' ] || fail "the free shipping coupon took the fee of the mixed order"
	[ "$(sql "SELECT COALESCE(MIN(ROUND(value, 2)), 0) > -25.91 FROM oc_order_total WHERE order_id = $order AND code = 'coupon'")" = 1 ] || fail "the free shipping coupon discounted more than the shipping of the mixed order"

	echo "Running Playwright $PLAYWRIGHT_VERSION: virtual products fee turned off"
	sql "DELETE FROM oc_cart; UPDATE oc_setting SET value = '0' WHERE \`key\` = 'shipping_frenet_virtual_fee'"
	playwright @virtual-fee-off
	sql "DELETE FROM oc_cart; UPDATE oc_setting SET value = '$TOKEN' WHERE \`key\` = 'shipping_frenet_token'"

	echo "Running Playwright $PLAYWRIGHT_VERSION: package split turned off, with 3 notebooks of 15 kg"
	add_product 1008 'E2E-NOTEBOOK-15KG' 100 1 15 kg 30 4 20 cm
	add_product 1009 'E2E-SACO-4KG5' 20 1 4.5 kg 30 10 20 cm
	add_product 1010 'E2E-GELADEIRA-35KG' 500 1 35 kg 60 60 170 cm
	sql "DELETE FROM oc_cart"
	set_setting token packages
	clear_quote_cache
	playwright @packages-off

	echo "Running Playwright $PLAYWRIGHT_VERSION: package split turned on in the settings"
	playwright @packages-settings
	settings=$(sql "SELECT CONCAT(\`key\`, '=', value) FROM oc_setting WHERE \`key\` IN ('shipping_frenet_package_split', 'shipping_frenet_package_max_weight', 'shipping_frenet_max_unit_quantity') ORDER BY \`key\`")
	[ "$settings" = "$(printf 'shipping_frenet_max_unit_quantity=5000\nshipping_frenet_package_max_weight=30\nshipping_frenet_package_split=1')" ] || fail "the package split was saved as: $(tr '\n' ' ' <<< "$settings")"

	echo "Running Playwright $PLAYWRIGHT_VERSION: 45 kg in packages of 30 and 15 kg, in the simulator, at checkout and in the order"
	sql "DELETE FROM oc_cart; DELETE FROM oc_frenet_simulator_limit"
	clear_quote_cache
	playwright @packages-split
	order=$(last_order)
	[ "$(sql "SELECT ROUND(value, 2) FROM oc_order_total WHERE order_id = $order AND code = 'shipping'")" = 65.00 ] || fail "the order did not keep the PAC of the packages"
	[[ "$(sql "SELECT shipping_method FROM oc_order WHERE order_id = $order")" == *PAC* ]] || fail "the order does not keep the name of the PAC of the packages"

	echo "Running Playwright $PLAYWRIGHT_VERSION: 58.5 kg in packages of 27, 27 and 4.5 kg, the last without PAC"
	sql "DELETE FROM oc_cart"
	clear_quote_cache
	playwright @packages-missing

	echo "Running Playwright $PLAYWRIGHT_VERSION: a fridge of 35 kg, heavier than the package"
	sql "DELETE FROM oc_cart"
	clear_quote_cache
	playwright @packages-heavy
	grep -q 'ERROR Cart of 50 kg quoted whole, without Correios split in packages: one unit of E2E-GELADEIRA-35KG weighs 35 kg, more than the package limit of 30 kg' <<< "$(store_log frenet.log)" || fail "frenet.log does not say why the cart with the fridge was not split"

	echo "Running Playwright $PLAYWRIGHT_VERSION: maximum quantity per line of 2"
	sql "DELETE FROM oc_cart"
	set_setting max_unit_quantity 2
	clear_quote_cache
	playwright @packages-quantity
	set_setting max_unit_quantity 5000

	echo "Running Playwright $PLAYWRIGHT_VERSION: messages of the Frenet API in the rate names, with the token packages-msg"
	sql "DELETE FROM oc_cart; DELETE FROM oc_frenet_simulator_limit"
	set_setting token packages-msg
	clear_quote_cache
	playwright @packages-messages

	echo "Running Playwright $PLAYWRIGHT_VERSION: the package of 15 kg answered with 429 in every attempt, with the token packages-busy"
	sql "DELETE FROM oc_cart"
	set_setting token packages-busy
	clear_quote_cache
	playwright @packages-busy
	grep -q 'ERROR Package 2 could not be quoted, Correios left out: The Frenet API gave no usable answer after 3 attempt(s). Last error: HTTP 429: Too many requests' <<< "$(store_log frenet.log)" || fail "frenet.log does not say that package 2 left Correios out"

	echo "Running Playwright $PLAYWRIGHT_VERSION: simulator limited to 5 quotes per IP and minute, with simulations of 3 quotes each"
	sql "DELETE FROM oc_cart; DELETE FROM oc_frenet_simulator_limit"
	set_setting token packages
	set_setting simulator_limit 5
	clear_quote_cache
	playwright @packages-simulator-limit
	frenet_log=$(store_log frenet.log)
	[ "$(grep -c 'Simulator quote limit reached (5 quotes per 60 seconds)' <<< "$frenet_log")" = 1 ] || fail "frenet.log does not have the block of the split simulations exactly once"
	sql "DELETE FROM oc_cart; DELETE FROM oc_frenet_simulator_limit; DELETE FROM oc_setting WHERE \`key\` = 'shipping_frenet_simulator_limit'"
	set_setting package_split 0
	set_setting token "$TOKEN"

	echo "Running Playwright $PLAYWRIGHT_VERSION: settings saved with a postcode of 4 digits and Frenet enabled without a token"
	sql "DELETE FROM oc_setting WHERE \`key\` = 'shipping_frenet_token'; DELETE FROM oc_cart"
	E2E_SCENARIO=invalid playwright @settings
	[ "$(sql "SELECT value FROM oc_setting WHERE \`key\` = 'shipping_frenet_postcode'")" = 01310-100 ] || fail "the invalid settings changed the origin postcode"
	[ "$(sql "SELECT COUNT(*) FROM oc_setting WHERE \`key\` = 'shipping_frenet_token'")" = 0 ] || fail "the invalid settings saved a token"

	echo "Running Playwright $PLAYWRIGHT_VERSION: settings saved with the token, 2 additional days and the tax class, checked at checkout"
	E2E_SCENARIO=valid playwright @settings
	settings=$(sql "SELECT CONCAT(\`key\`, '=', value) FROM oc_setting WHERE \`key\` IN ('shipping_frenet_token', 'shipping_frenet_postcode', 'shipping_frenet_additional_days', 'shipping_frenet_tax_class_id', 'shipping_frenet_geo_zone_id', 'shipping_frenet_delivery_time') ORDER BY \`key\`")
	[ "$settings" = "$(printf 'shipping_frenet_additional_days=2\nshipping_frenet_delivery_time=1\nshipping_frenet_geo_zone_id=0\nshipping_frenet_postcode=01310-100\nshipping_frenet_tax_class_id=901\nshipping_frenet_token=%s' "$TOKEN")" ] || fail "the settings were saved as: $(tr '\n' ' ' <<< "$settings")"

	echo "Running Playwright $PLAYWRIGHT_VERSION: Frenet limited to the Sao Paulo geo zone, with the customer in Rio de Janeiro"
	sql "DELETE FROM oc_cart"
	E2E_SCENARIO=geozone playwright @settings
	[ "$(sql "SELECT value FROM oc_setting WHERE \`key\` = 'shipping_frenet_geo_zone_id'")" = 902 ] || fail "the geo zone was not saved"
	[ "$(sql "SELECT value FROM oc_setting WHERE \`key\` = 'shipping_frenet_msg_prazo'")" = '%s - Entrega &lt;rápida&gt; &amp; &quot;segura&quot; em %d dia(s)' ] || fail "the delivery time message was not saved escaped once, as the core saves every field"
	sql "UPDATE oc_setting SET value = '0' WHERE \`key\` = 'shipping_frenet_geo_zone_id'"

	echo "Running Playwright $PLAYWRIGHT_VERSION: Frenet tracking code and link on the order screen, in getOrder() and in My account"
	sql "DELETE FROM oc_cart"
	playwright @tracking-order
	[ "$(sql "SELECT CONCAT(frenet_tracking_code, ' ', frenet_tracking_url) FROM oc_frenet_order WHERE order_id = 1")" = 'AA123456789BR https://rastreio.frenet.com.br/COR/AA123456789BR' ] || fail "order 1 does not keep the tracking for the uninstall"
	[ "$(sql "SELECT COUNT(*) FROM oc_frenet_order")" = 1 ] || fail "the deleted order kept its tracking"
	[ "$(sql "SELECT COUNT(*) FROM oc_extension WHERE type = 'fraud'")" = 0 ] || fail "the anti-fraud extension of the tracking test is still installed"
	check_tracking_install
fi

echo "Checking the order, the settings, the mock, the library and the logs"
order=$(sql "SELECT * FROM oc_order WHERE order_id = 1 AND order_status_id > 0\G")
[[ $order == *frenet.0* ]] || fail "order 1 was not placed with a Frenet shipping code"
[[ $order == *SEDEX* || $order == *PAC* ]] || fail "order 1 does not keep the name of the Frenet service"
saved_token=$(sql "SELECT value FROM oc_setting WHERE \`key\` = 'shipping_frenet_token'")
[ "$saved_token" = "$TOKEN" ] || fail "shipping_frenet_token is '$saved_token', expected '$TOKEN'"
legacy=$(sql "SELECT COUNT(*) FROM oc_setting WHERE \`key\` LIKE 'shipping_frenet_contrato_%'")
[ "$legacy" = 0 ] || fail "$legacy setting(s) of version 1.0.0 are still saved"
grep -q "\"token\":\"$TOKEN\"" "$WORK/log/requests.jsonl" || fail "the mock received no quote with the token $TOKEN"
grep -q '"PlatformName":"OpenCart4"' "$WORK/log/requests.jsonl" || fail "the quote did not identify the platform as OpenCart4"
grep -q "\"user-agent\":\"Frenet-OpenCart4/3.0.0 (OpenCart $OC_VERSION)\"" "$WORK/log/requests.jsonl" || fail "the quote did not send the module and OpenCart versions"
dc exec -T -u www-data web php /check-library.php || fail "the Frenet library did not load with the OpenCart autoloader"
php_errors=$(store_log error.log | grep -ci 'frenet' || true)
[ "$php_errors" = 0 ] || fail "error.log has $php_errors line(s) about Frenet"

if [ "$MODE" = install ]; then
	echo "Running Playwright $PLAYWRIGHT_VERSION: Frenet uninstalled"
	playwright @uninstall
	[ "$(sql "SELECT COUNT(*) FROM oc_event WHERE code = 'frenet_simulator'")" = 0 ] || fail "the uninstall kept the simulator event"
	[ "$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'opencart' AND TABLE_NAME = 'oc_frenet_simulator_limit'")" = 0 ] || fail "the uninstall kept the table of the simulator limit"
	[ "$(sql "SELECT COUNT(*) FROM oc_event WHERE code LIKE 'frenet\\_tracking\\_%'")" = 0 ] || fail "the uninstall kept the tracking events"
	[ "$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'opencart' AND TABLE_NAME = 'oc_frenet_order'")" = 0 ] || fail "the uninstall kept the tracking table"
	[ "$(sql "SELECT COUNT(*) FROM oc_extension WHERE type = 'total' AND code = 'frenet'")" = 0 ] || fail "the uninstall kept the Frenet total"
	[ "$(sql "SELECT COUNT(*) FROM oc_setting WHERE code = 'total_frenet'")" = 0 ] || fail "the uninstall kept the settings of the Frenet total"
	[ "$(total_permissions access)" = 0 ] && [ "$(total_permissions modify)" = 0 ] || fail "the uninstall kept the permissions of the Frenet total"
fi

echo "OK: OpenCart $OC_VERSION (PHP $PHP_VERSION) $MODE: Frenet quoted over HTTPS and order 1 placed with $(grep -o 'frenet\.[0-9A-Z]*' <<< "$order" | head -1)"
