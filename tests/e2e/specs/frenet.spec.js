const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');

const PACKAGE = path.resolve(process.env.FRENET_PACKAGE || 'opencartfrenetv4.ocmod.zip');
const PREVIOUS_PACKAGE = process.env.FRENET_PREVIOUS_PACKAGE ? path.resolve(process.env.FRENET_PREVIOUS_PACKAGE) : '';
const PACKAGE_NAME = 'Frenet';
const CUSTOMER = { email: 'e2e@example.com', password: 'e2e-password' };
const PRODUCT_ID = 40;
const UNAVAILABLE = 'Frenet shipping is unavailable right now. Choose another delivery option or try again in a moment.';
const NO_SERVICES = 'No Frenet delivery option serves this address.';
const POSTCODE = 'Enter a valid postcode to see the Frenet delivery options.';
const TOKEN_SAVED = 'Token saved. Leave blank to keep it.';
const SAVE_ROUTE = /route=extension(\/|%2F)opencartfrenetv4(\/|%2F)shipping(\/|%2F)frenet(\||%7C|\.)save/;
const REQUESTS = path.join(__dirname, '..', '.work', 'log', 'requests.jsonl');
const SCENARIOS = {
	slow: { error: UNAVAILABLE, limit: 2 * 2000 + 300 + 1000 },
	'status-503': { error: UNAVAILABLE },
	'status-401': { error: UNAVAILABLE },
	empty: { error: NO_SERVICES },
	'with-errors': { names: [/^SEDEX - 3 dia\(s\) - /, /^Jadlog Package - /] },
	broken: { error: UNAVAILABLE },
	postcode: { error: POSTCODE, quotes: 0 }
};
const item = (values) => ({ Weight: 1, Length: 16, Height: 2, Width: 11, Diameter: 0, SKU: '', Category: '', isFragile: false, Quantity: 1, ...values });
const ITEMS = {
	mixed: {
		products: [[1001, 2], [1002, 1]],
		coupon: 'FRENET10',
		invoice: 180,
		items: [item({ Weight: 0.3, Length: 30, Height: 2, Width: 20, SKU: 'CAM-AZ-M', Category: 'Desktops|Phones & PDAs', Quantity: 2 })]
	},
	units: {
		products: [[1003, 1], [1004, 1], [1005, 1]],
		coupon: '',
		invoice: 60,
		items: [
			item({ Weight: 0.907194, Length: 20.32, Height: 10.16, Width: 15.24, SKU: 'E2E-LB-IN' }),
			item({ Weight: 0.453592, Length: 20, Height: 5, Width: 12, SKU: 'E2E-OZ-MM' }),
			item({ Weight: 1, Length: 16, Height: 2, Width: 11, SKU: 'E2E-SEM-MEDIDAS' })
		]
	},
	unknown: {
		products: [[1007, 1]],
		coupon: '',
		invoice: 40,
		items: [item({ Weight: 2, Length: 30, Height: 2, Width: 20, SKU: 'E2E-SEM-CLASSE' })]
	}
};
const SIMULATOR_UNITS = { 1003: ITEMS.units.items[0], 1007: ITEMS.unknown.items[0] };
const readRequests = () => (fs.existsSync(REQUESTS) ? fs.readFileSync(REQUESTS, 'utf8').split('\n').filter((line) => line.trim() !== '').map((line) => JSON.parse(line)) : []);
const SIMULATOR_ROUTE = 'index.php?route=extension/opencartfrenetv4/shipping/frenet|quote';
const SIMULATOR_POSTCODE = 'Enter a valid postcode, such as 01310-100.';
const SIMULATOR_LIMIT = 'Too many shipping estimates in a short time. Wait a minute and try again.';
const SIMULATOR_OFF = 'With the simulator disabled, the product page doesn\'t estimate shipping and shows nothing to the buyer. Shipping is still quoted in the cart and at checkout.';
const SIMULATOR_FORM = { product_id: '1001', quantity: '2', postcode: '20040-020' };
const route = (path, method) => new RegExp(`route=${path}(\\||%7C|\\.)${method}`, 'i');

const watch = (page) => {
	const errors = [];

	page.on('pageerror', (error) => errors.push(`js: ${error.message}`));
	page.on('response', (response) => {
		if (response.status() >= 500) errors.push(`${response.status()} ${response.url()}`);
	});

	return errors;
};

const login = async (page) => {
	await page.goto('admin/');
	await page.locator('input[name=username]').fill('admin');
	await page.locator('input[name=password]').fill('admin');
	await page.locator('button[type=submit]').click();
	await expect(page).toHaveURL(/user_token=/);

	return new URL(page.url()).searchParams.get('user_token');
};

const upload = async (page, token, file) => {
	await page.goto(`admin/index.php?route=marketplace/installer&user_token=${token}`);

	const chooser = page.waitForEvent('filechooser');

	await page.locator('#button-upload').click();
	await (await chooser).setFiles(file);
	await expect(page.locator('#extension tr', { hasText: PACKAGE_NAME })).toBeVisible({ timeout: 120000 });
	await expect(page.locator('#alert .alert-danger')).toHaveCount(0);
};

const installPackage = async (page, version) => {
	const row = page.locator('#extension tr', { hasText: PACKAGE_NAME });

	await expect(row).toContainText(version);
	await row.locator('a.btn-success').click();
	await expect(row.locator('a.btn-warning')).toBeVisible({ timeout: 120000 });
	await expect(page.locator('#alert .alert-danger')).toHaveCount(0);
};

const shippingRow = async (page, token) => {
	await page.goto(`admin/index.php?route=marketplace/extension&type=shipping&user_token=${token}`);

	const row = page.locator('#extension tr', { hasText: 'Frenet' });

	await expect(row).toHaveCount(1);

	return row;
};

const installShipping = async (page, token) => {
	const row = await shippingRow(page, token);

	await row.locator('a.btn-success').click();
	await expect(page.locator('#extension tr', { hasText: 'Frenet' }).locator('a.btn-primary')).toBeVisible();
	await expect(page.locator('#alert .alert-danger')).toHaveCount(0);
};

const openSettings = async (page, token) => {
	const row = await shippingRow(page, token);

	await row.locator('a.btn-primary').click();
	await expect(page).toHaveURL(/route=extension\/opencartfrenetv4\/shipping\/frenet/);
	await expect(page.locator('h1')).toHaveText('Frenet');
	await expect(page.locator('#input-postcode')).toBeVisible();
};

const checkSettings = async (page, token, migrated, testInfo) => {
	await openSettings(page, token);
	await expect(page.locator('#frenet-migrated')).toHaveCount(migrated ? 1 : 0);
	await expect(page.locator('#frenet-token-required')).toHaveCount(0);
	await expect(page.locator('#input-token')).toHaveValue('');
	await expect(page.locator('#input-token')).toHaveAttribute('type', 'password');
	await expect(page.locator('#input-token')).toHaveAttribute('placeholder', TOKEN_SAVED);
	await expect(page.locator('#button-back')).toHaveAttribute('href', /route=marketplace(\/|%2F)extension.*type=shipping/);
	await expect(page.locator('#frenet-version')).toHaveText(/3\.0\.0/);
	await expect(page.locator('#input-timeout')).toHaveValue('5');
	await expect(page.locator('#input-attempts')).toHaveValue('3');
	await expect(page.locator('#input-debug')).toHaveValue('0');
	await expect(page.locator('#input-weight-class option:checked')).toHaveText(/Kilogram/);
	await expect(page.locator('#input-length-class option:checked')).toHaveText(/Centimeter/);
	await expect(page.locator('#input-minimum-height')).toHaveValue('2');
	await expect(page.locator('#input-minimum-width')).toHaveValue('11');
	await expect(page.locator('#input-minimum-length')).toHaveValue('16');
	await expect(page.locator('#input-default-weight')).toHaveValue('1');
	await expect(page.locator('#input-simulator')).toHaveValue('1');
	await expect(page.locator('#input-simulator-limit')).toHaveValue('60');
	await expect(page.locator('#input-virtual-fee')).toHaveValue('0');
	await expect(page.locator('#input-virtual-fee-amount')).toHaveValue('');
	await expect(page.locator('#input-virtual-fee-name')).toHaveValue('');
	await expect(page.locator('#input-package-split')).toHaveValue('0');
	await expect(page.locator('#input-package-max-weight')).toHaveValue('30');
	await expect(page.locator('#input-max-unit-quantity')).toHaveValue('5000');
	await page.screenshot({ path: testInfo.outputPath('settings.png'), fullPage: true });
};

const saveSettings = async (page) => {
	const saved = page.waitForResponse((response) => response.request().method() === 'POST' && SAVE_ROUTE.test(response.url()));

	await page.locator('button[form="form-frenet"]').click();

	const response = await saved;

	expect(response.headers()['content-type']).toContain('application/json');

	return response.json();
};

const saveDefaultMinimums = async (page, token, testInfo) => {
	await openSettings(page, token);
	await page.locator('#input-minimum-height').fill('0');
	await page.locator('#input-default-weight').fill('0');
	await saveSettings(page);
	await expect(page.locator('#alert .alert-success')).toContainText('Minimum height (cm) must be greater than zero: 2 used.');
	await expect(page.locator('#input-minimum-height')).toHaveValue('2');
	await expect(page.locator('#input-default-weight')).toHaveValue('1');
	await page.screenshot({ path: testInfo.outputPath('settings-defaults.png'), fullPage: true });
	await openSettings(page, token);
	await expect(page.locator('#input-minimum-height')).toHaveValue('2');
	await expect(page.locator('#input-default-weight')).toHaveValue('1');
	await expect(page.locator('#input-minimum-width')).toHaveValue('11');
};

const openCheckout = async (page) => {
	await page.goto('index.php?route=checkout/checkout');
	await expect(page.locator('#input-shipping-address option')).toHaveCount(2);
};

const loginCustomer = async (page) => {
	await page.goto('index.php?route=account/login');
	await page.locator('#input-email').fill(CUSTOMER.email);
	await page.locator('#input-password').fill(CUSTOMER.password);
	await page.locator('#form-login button[type=submit]').click();
	await expect(page).toHaveURL(/account\/account/);
};

const startCheckout = async (page, products = [[PRODUCT_ID, 1]], coupon = '') => {
	await loginCustomer(page);

	for (const [product_id, quantity] of products) {
		const added = await page.request.post('index.php?route=checkout/cart|add', { form: { product_id: String(product_id), quantity: String(quantity) } });

		expect(added.ok()).toBeTruthy();
	}

	if (coupon) await applyCoupon(page, coupon);

	await openCheckout(page);
};

const applyCoupon = async (page, coupon) => {
	for (const extension of ['extension/opencart/checkout/coupon', 'extension/opencart/total/coupon']) {
		const response = await page.request.post(`index.php?route=${extension}|save`, { form: { coupon } });
		const json = await response.json().catch(() => ({}));

		if (json.success) return;
	}

	throw new Error(`the coupon ${coupon} was not applied`);
};

const chooseShippingAddress = async (page, modal) => {
	const summary = modal ? page.waitForResponse(route('checkout/confirm', 'confirm')) : null;

	await page.locator('#input-shipping-address').selectOption({ index: 1 });

	if (summary) await (await summary).finished();
};

const showShippingMethods = async (page) => {
	const modal = (await page.locator('#button-shipping-methods').count()) > 0;
	const quoted = page.waitForResponse(route('checkout/shipping_method', modal ? 'quote' : 'getMethods'));
	let started = Date.now();

	await chooseShippingAddress(page, modal);

	if (modal) {
		started = Date.now();
		await page.locator('#button-shipping-methods').click();
	}

	await quoted;

	const milliseconds = Date.now() - started;

	if (modal) {
		return {
			milliseconds,
			list: page.locator('#modal-shipping'),
			frenet: page.locator('#modal-shipping label[for^="input-shipping-method-frenet-"]'),
			error: page.locator('#modal-shipping .alert-danger'),
			others: page.locator('#modal-shipping input[name=shipping_method]:not([value^="frenet."])')
		};
	}

	return {
		milliseconds,
		list: page.locator('#input-shipping-method'),
		frenet: page.locator('#input-shipping-method option[value^="frenet."]'),
		error: page.locator('#input-shipping-method optgroup[label="Frenet"] option[disabled]'),
		others: page.locator('#input-shipping-method option[value*="."]:not([value^="frenet."])')
	};
};

const checkout = async (page, services, testInfo) => {
	await startCheckout(page);
	const modal = (await page.locator('#button-shipping-methods').count()) > 0;

	await chooseShippingAddress(page, modal);

	const name = modal ? await chooseInModal(page, services, testInfo) : await chooseInSelect(page, services, testInfo);

	await choosePayment(page);
	await expect(page.locator('#checkout-confirm')).toContainText(name);
	await page.locator('#button-confirm').click();
	await expect(page).toHaveURL(/checkout\/success/, { timeout: 60000 });

	return name;
};

const chooseInSelect = async (page, services, testInfo, shot = 'checkout-shipping') => {
	const options = page.locator('#input-shipping-method option[value^="frenet."]');

	await expect(options).toHaveCount(services, { timeout: 60000 });

	const option = options.first();
	const name = (await option.innerText()).replace(/\s+-\s+[^-]*$/, '').trim();

	await page.screenshot({ path: testInfo.outputPath(`${shot}.png`), fullPage: true });

	const payment_methods = page.waitForResponse(route('checkout/payment_method', 'getMethods'));

	await page.locator('#input-shipping-method').selectOption(await option.getAttribute('value'));
	await payment_methods;

	return name;
};

const chooseInModal = async (page, services, testInfo, shot = 'checkout-shipping') => {
	await page.locator('#button-shipping-methods').click();

	const radios = page.locator('#modal-shipping input[name=shipping_method][value^="frenet."]');

	await expect(radios).toHaveCount(services, { timeout: 60000 });

	const radio = radios.first();
	const name = (await page.locator(`label[for="${await radio.getAttribute('id')}"]`).innerText()).replace(/\s+-\s+[^-]*$/, '').trim();

	await radio.check();
	await page.screenshot({ path: testInfo.outputPath(`${shot}.png`), fullPage: true });
	await page.locator('#button-shipping-method').click();
	await expect(page.locator('#input-shipping-code')).toHaveValue(await radio.getAttribute('value'));

	return name;
};

const choosePayment = async (page, code = 'cod') => {
	if (await page.locator('#button-payment-methods').count()) {
		await page.locator('#button-payment-methods').click();
		await page.locator(`#modal-payment input[name=payment_method][value^="${code}"]`).check();
		await page.locator('#button-payment-method').click();
		await expect(page.locator('#input-payment-code')).toHaveValue(new RegExp(`^${code}`));
	} else {
		const option = page.locator(`#input-payment-method option[value^="${code}"]`);

		await expect(option).toHaveCount(1, { timeout: 60000 });

		const saved = page.waitForResponse(route('checkout/payment_method', 'save'));

		await page.locator('#input-payment-method').selectOption(await option.getAttribute('value'));
		await saved;
	}

	const agree = page.locator('#input-checkout-agree, #input-agree');

	if (await agree.count()) await agree.check();

	await expect(page.locator('#button-confirm')).toBeVisible({ timeout: 60000 });
};

const checkOrder = async (page, token, name, testInfo) => {
	await page.goto(`admin/index.php?route=sale/order|info&order_id=1&user_token=${token}`);
	await expect(page.locator('#content')).toContainText(name);
	await page.screenshot({ path: testInfo.outputPath('admin-order.png'), fullPage: true });
};

test('@install installs the package, shows the version, quotes a single service at checkout and places the order', async ({ page }, testInfo) => {
	const errors = watch(page);
	const token = await login(page);
	let name = '';

	await test.step('Extensions > Installer uploads and installs opencartfrenetv4.ocmod.zip 3.0.0', async () => {
		await upload(page, token, PACKAGE);
		await installPackage(page, '3.0.0');
		await page.screenshot({ path: testInfo.outputPath('installer.png'), fullPage: true });
	});
	await test.step('Extensions > Extensions > Shipping installs Frenet', () => installShipping(page, token));
	await test.step('The settings show the token and the module version', () => checkSettings(page, token, false, testInfo));
	await test.step('A minimum height and a default weight saved as zero go back to the defaults', () => saveDefaultMinimums(page, token, testInfo));
	await test.step('Checkout offers the only Frenet service and places the order', async () => {
		name = await checkout(page, 1, testInfo);
	});
	await test.step('The order keeps the Frenet shipping', () => checkOrder(page, token, name, testInfo));

	expect(errors).toEqual([]);
});

test('@legacy installs version 1.0.0 from Extensions > Installer', async ({ page }, testInfo) => {
	const errors = watch(page);
	const token = await login(page);

	await test.step('Extensions > Installer uploads and installs version 1.0.0', async () => {
		await upload(page, token, PREVIOUS_PACKAGE);
		await installPackage(page, '1.0.0');
	});
	await test.step('Extensions > Extensions > Shipping installs Frenet', () => installShipping(page, token));
	await page.screenshot({ path: testInfo.outputPath('legacy-installed.png'), fullPage: true });

	expect(errors).toEqual([]);
});

test('@upgrade quotes with the token of version 1.0.0 before the settings are opened, then moves it to the new key', async ({ page }, testInfo) => {
	const errors = watch(page);
	const token = await login(page);
	let name = '';

	await test.step('Checkout offers the Frenet services with the saved token and places the order', async () => {
		name = await checkout(page, 2, testInfo);
	});

	await test.step('The product page has no simulator until the settings are opened', async () => {
		await openProduct(page, PRODUCT_ID);
		await expect(page.locator('#frenet-simulator')).toHaveCount(0);
	});
	await test.step('The settings show the token moved to the new key and the module version', () => checkSettings(page, token, true, testInfo));
	await test.step('The product page shows the simulator once the settings were opened', async () => {
		await openProduct(page, PRODUCT_ID);
		await simulate(page, '20040-020');
		await expect(page.locator('#frenet-simulator-result tr')).not.toHaveCount(0);
		await page.screenshot({ path: testInfo.outputPath('simulator-upgrade.png'), fullPage: true });
	});
	await test.step('The order keeps the Frenet shipping', () => checkOrder(page, token, name, testInfo));

	expect(errors).toEqual([]);
});

test('@block shows in the Frenet block of the checkout what the Frenet API answered for the scenario of the run', async ({ page }, testInfo) => {
	const scenario = process.env.E2E_SCENARIO || '';
	const expected = SCENARIOS[scenario];

	test.skip(!scenario, 'no scenario');
	expect(expected, `unknown scenario ${scenario}`).toBeDefined();

	const errors = watch(page);
	const sent = readRequests().length;

	await login(page);
	await startCheckout(page);

	const block = await showShippingMethods(page);

	if (expected.error) {
		await expect(block.error).toHaveText(expected.error, { timeout: 60000 });
		await expect(block.frenet).toHaveCount(0);
		await expect(page.locator('body')).not.toContainText(/\.php|opencartfrenetv4|Frenet\\/);
	} else {
		await expect(block.frenet).toHaveCount(expected.names.length, { timeout: 60000 });
		await expect(block.error).toHaveCount(0);

		for (const [index, name] of expected.names.entries()) {
			await expect(block.frenet.nth(index)).toHaveText(name);
		}
	}

	if (expected.limit) expect(block.milliseconds).toBeLessThan(expected.limit);
	if ('quotes' in expected) expect(readRequests().length - sent).toBe(expected.quotes);

	await expect(block.others.first()).toBeAttached();
	await page.screenshot({ path: testInfo.outputPath(`checkout-${scenario}.png`), fullPage: true });
	await fs.promises.writeFile(testInfo.outputPath(`checkout-${scenario}.json`), JSON.stringify({
		scenario,
		frenet: await block.frenet.allInnerTexts(),
		error: await block.error.allInnerTexts(),
		others: await block.others.count(),
		milliseconds: block.milliseconds
	}, null, 2));

	expect(errors).toEqual([]);
});

test('@items sends to Frenet the shipped items of the cart in kilograms and centimetres, with the SKU, the categories and the declared value', async ({ page }, testInfo) => {
	const scenario = process.env.E2E_SCENARIO || '';
	const expected = ITEMS[scenario];

	test.skip(!scenario, 'no scenario');
	expect(expected, `unknown scenario ${scenario}`).toBeDefined();

	const errors = watch(page);
	const sent = readRequests().length;

	await login(page);
	await startCheckout(page, expected.products, expected.coupon);

	const block = await showShippingMethods(page);

	await expect(block.frenet).toHaveCount(1, { timeout: 60000 });
	await expect.poll(() => readRequests().length).toBeGreaterThan(sent);

	const body = readRequests().at(-1).body;

	await page.screenshot({ path: testInfo.outputPath(`checkout-${scenario}.png`), fullPage: true });
	await fs.promises.writeFile(testInfo.outputPath(`quote-${scenario}.json`), JSON.stringify(body, null, 2));

	expect(body.ShippingItemArray).toEqual(expected.items);
	expect(body.ShipmentInvoiceValue).toBe(expected.invoice);
	expect(body.Coupom).toBe(expected.coupon);
	expect(body.RecipientCEP).toBe('20040020');
	expect(errors).toEqual([]);
});

const DELIVERY_MESSAGE = '%s - Entrega <rápida> & "segura" em %d dia(s)';

const SETTINGS = {
	invalid: {
		fill: { '#input-postcode': '0131', '#input-token': '' },
		status: '1',
		token_required: true,
		errors: {
			'#error-postcode': 'The origin postcode must have 8 digits, such as 01310-100.',
			'#error-token': 'Enter the token generated in the Frenet panel to enable the shipping.'
		}
	},
	valid: {
		fill: { '#input-postcode': '01310100', '#input-token': 'single-service', '#input-msg-prazo': '', '#input-additional-days': '2' },
		status: '1',
		delivery_time: '1',
		tax_class: 'Frenet E2E',
		geo_zone: '0',
		postcode: '01310-100',
		token_required: true,
		frenet: [/^SEDEX - Average 5 day\(s\) - \$46\.75/]
	},
	geozone: {
		fill: { '#input-msg-prazo': DELIVERY_MESSAGE },
		geo_zone_name: 'Sao Paulo E2E',
		msg_prazo: DELIVERY_MESSAGE,
		frenet: []
	}
};

test('@settings saves the settings by AJAX, validates them and applies the tax, delivery time and geo zone at checkout', async ({ page }, testInfo) => {
	const scenario = process.env.E2E_SCENARIO || '';
	const expected = SETTINGS[scenario];

	test.skip(!scenario, 'no scenario');
	expect(expected, `unknown scenario ${scenario}`).toBeDefined();

	const errors = watch(page);
	const token = await login(page);

	await openSettings(page, token);

	for (const [selector, value] of Object.entries(expected.fill)) {
		await page.locator(selector).fill(value);
	}

	if (expected.status) await page.locator('#input-status').selectOption(expected.status);
	if (expected.delivery_time) await page.locator('#input-delivery-time').selectOption(expected.delivery_time);
	if (expected.tax_class) await page.locator('#input-tax-class').selectOption({ label: expected.tax_class });
	if (expected.geo_zone) await page.locator('#input-geo-zone').selectOption(expected.geo_zone);
	if (expected.geo_zone_name) await page.locator('#input-geo-zone').selectOption({ label: expected.geo_zone_name });

	await expect(page.locator('#frenet-token-required')).toHaveCount(expected.token_required ? 1 : 0);

	const json = await saveSettings(page);

	if (expected.errors) {
		expect(json.success).toBeUndefined();
		await expect(page.locator('#alert .alert-danger')).toContainText('the settings were not saved');

		for (const [selector, text] of Object.entries(expected.errors)) {
			await expect(page.locator(selector)).toHaveText(text);
			await expect(page.locator(selector.replace('#error-', '#input-'))).toHaveClass(/is-invalid/);
		}

		await page.screenshot({ path: testInfo.outputPath(`settings-${scenario}.png`), fullPage: true });
		expect(errors).toEqual([]);

		return;
	}

	await expect(page.locator('#alert .alert-success')).toBeVisible();
	await expect(page.locator('#frenet-token-required')).toHaveCount(0);
	await expect(page.locator('#input-token')).toHaveValue('');
	if (expected.postcode) await expect(page.locator('#input-postcode')).toHaveValue(expected.postcode);
	await page.screenshot({ path: testInfo.outputPath(`settings-${scenario}.png`), fullPage: true });

	await openSettings(page, token);
	await expect(page.locator('#input-token')).toHaveAttribute('placeholder', TOKEN_SAVED);
	await expect(page.locator('#frenet-token-required')).toHaveCount(0);
	if (expected.tax_class) await expect(page.locator('#input-tax-class option:checked')).toHaveText(expected.tax_class);
	if (expected.msg_prazo) await expect(page.locator('#input-msg-prazo')).toHaveValue(expected.msg_prazo);

	await startCheckout(page);

	const block = await showShippingMethods(page);

	await expect(block.others.first()).toBeAttached({ timeout: 60000 });
	await expect(block.frenet).toHaveCount(expected.frenet.length);

	for (const [index, name] of expected.frenet.entries()) {
		await expect(block.frenet.nth(index)).toHaveText(name);
	}

	if (expected.frenet.length === 0) {
		await expect(block.error).toHaveCount(0);
		await expect(block.list).not.toContainText('Frenet');
	}

	await page.screenshot({ path: testInfo.outputPath(`checkout-${scenario}.png`), fullPage: true });
	expect(errors).toEqual([]);
});

const CACHE_VISITS = { repeat: 2, failure: 3 };

test('@cache quotes the same cart once and quotes it again after a failure', async ({ page }, testInfo) => {
	const scenario = process.env.E2E_SCENARIO || '';
	const visits = CACHE_VISITS[scenario];

	test.skip(!scenario, 'no scenario');
	expect(visits, `unknown scenario ${scenario}`).toBeDefined();

	const errors = watch(page);

	await login(page);

	for (let visit = 1; visit <= visits; visit++) {
		if (visit === 1) {
			await startCheckout(page);
		} else {
			await openCheckout(page);
		}

		const block = await showShippingMethods(page);

		await expect(block.others.first()).toBeAttached({ timeout: 60000 });

		if (visit === visits) {
			await expect(block.frenet.first()).toBeAttached();
			await expect(block.error).toHaveCount(0);
		}
	}

	await page.screenshot({ path: testInfo.outputPath(`checkout-cache-${scenario}.png`), fullPage: true });
	expect(errors).toEqual([]);
});

const openProduct = async (page, product_id) => {
	await page.goto(`index.php?route=product/product&product_id=${product_id}`);
	await expect(page.locator('#form-product')).toBeVisible();
};

const simulate = async (page, postcode, quantity = '') => {
	if (quantity) await page.locator('#input-quantity').fill(quantity);

	await page.locator('#input-frenet-postcode').fill(postcode);

	const answered = page.waitForResponse((response) => response.request().method() === 'POST' && route('extension/opencartfrenetv4/shipping/frenet', 'quote').test(response.url()));

	await page.locator('#input-frenet-postcode').press('Enter');

	const response = await answered;

	await expect(page.locator('#button-frenet-simulator')).toBeEnabled();

	return response;
};

const simulatedRates = async (page) => page.locator('#frenet-simulator-result tr').evaluateAll((rows) => rows.map((row) => Array.from(row.cells, (cell) => cell.innerText.trim())));

test('@simulator-page quotes the product page alone as the cart would, with the errors of the cart button', async ({ page }, testInfo) => {
	const errors = watch(page);
	let rates = [];

	await login(page);

	await test.step('The simulator comes right after the product form and a guest gets no postcode', async () => {
		const postcode = page.waitForResponse(route('extension/opencartfrenetv4/shipping/frenet', 'postcode'));

		await openProduct(page, 1001);
		await expect(page.locator('#frenet-simulator')).toHaveCount(1);

		const cart = await page.locator('#button-cart').boundingBox();
		const simulator = await page.locator('#frenet-simulator').boundingBox();

		expect(simulator.y).toBeGreaterThan(cart.y + cart.height);

		await page.locator('#input-frenet-postcode').focus();
		await postcode;
		await expect(page.locator('#input-frenet-postcode')).toHaveValue('');
	});
	await test.step('A postcode without 8 digits is refused under the field', async () => {
		await simulate(page, '2004');
		await expect(page.locator('#error-frenet-postcode')).toHaveText(SIMULATOR_POSTCODE);
		await expect(page.locator('#error-frenet-postcode')).toBeVisible();
		await expect(page.locator('#input-frenet-postcode')).toHaveClass(/is-invalid/);
	});
	await test.step('A valid postcode shows the Frenet rates of the quantity chosen', async () => {
		await simulate(page, '20040-020', '2');
		await expect(page.locator('#error-frenet-postcode')).toBeHidden();
		await expect(page.locator('#frenet-simulator-result tr')).not.toHaveCount(0);

		rates = await simulatedRates(page);

		await page.locator('#frenet-simulator').screenshot({ path: testInfo.outputPath('simulator.png') });
		await page.screenshot({ path: testInfo.outputPath('simulator-page.png'), fullPage: true });
	});
	await test.step('A product without shipping has no simulator', async () => {
		await openProduct(page, 1002);
		await expect(page.locator('#frenet-simulator')).toHaveCount(0);
	});
	await test.step('A quantity below the minimum of the product is refused', async () => {
		await openProduct(page, 1005);
		await simulate(page, '20040-020', '1');
		await expect(page.locator('#frenet-simulator-result .alert-danger')).toHaveText('The minimum quantity of this product is 2.');
		await expect(page.locator('#input-quantity')).toHaveClass(/is-invalid/);
	});
	await test.step('Required options left empty are refused under each option, as the cart button does', async () => {
		await openProduct(page, 42);
		await simulate(page, '20040-020', '2');
		await expect(page.locator('#form-product .invalid-feedback.d-block').first()).toContainText(/^Choose .+ to estimate the shipping\.$/);
		await expect(page.locator('#frenet-simulator-result tr')).toHaveCount(0);
		await page.screenshot({ path: testInfo.outputPath('simulator-options.png'), fullPage: true });
	});
	await test.step('A quote sent from another site is refused', async () => {
		const response = await page.request.post(SIMULATOR_ROUTE, { form: SIMULATOR_FORM, headers: { Origin: 'https://evil.example' } });

		expect(response.status()).toBe(403);
	});
	await test.step('A logged customer gets the postcode of the default address and the same rates', async () => {
		await loginCustomer(page);
		await openProduct(page, 1001);
		await expect(page.locator('#input-frenet-postcode')).toHaveValue('20040-020');
		await simulate(page, '20040-020', '2');
		expect(await simulatedRates(page)).toEqual(rates);
	});
	await test.step('The checkout of the same product offers the same Frenet rates', async () => {
		const added = await page.request.post('index.php?route=checkout/cart|add', { form: { product_id: '1001', quantity: '2' } });

		expect(added.ok()).toBeTruthy();

		await openCheckout(page);

		const block = await showShippingMethods(page);

		await expect(block.frenet).toHaveCount(rates.length, { timeout: 60000 });

		for (const [title, text] of rates) {
			await expect(block.list).toContainText(title);
			await expect(block.list).toContainText(text);
		}

		await page.screenshot({ path: testInfo.outputPath('simulator-checkout.png'), fullPage: true });
	});

	const bodies = readRequests().filter((request) => request.headers.token === 'simulator').map((request) => JSON.stringify(request.body));

	expect(bodies).toHaveLength(3);
	expect(new Set(bodies).size).toBe(1);
	expect(errors).toEqual([]);
});

test('@simulator-limit blocks the quotes of an IP above the limit per minute', async ({ page }, testInfo) => {
	const errors = watch(page);

	await openProduct(page, 1001);

	const statuses = [];

	for (let quote = 1; quote <= 3; quote++) {
		statuses.push((await page.request.post(SIMULATOR_ROUTE, { form: SIMULATOR_FORM })).status());
	}

	expect(statuses).toEqual([200, 200, 200]);

	const response = await simulate(page, '20040-020', '2');

	expect(response.status()).toBe(429);
	expect(Number(response.headers()['retry-after'])).toBeGreaterThan(0);
	expect(Number(response.headers()['retry-after'])).toBeLessThanOrEqual(60);
	await expect(page.locator('#frenet-simulator-result .alert-danger')).toHaveText(SIMULATOR_LIMIT);
	await page.locator('#frenet-simulator').screenshot({ path: testInfo.outputPath('simulator-limit.png') });
	expect(errors).toEqual([]);
});

test('@simulator-off warns in the settings and hides the simulator, with no message, from a product page opened before it was turned off', async ({ page, context }, testInfo) => {
	const errors = watch(page);
	const token = await login(page);
	const shop = await context.newPage();
	const shop_errors = watch(shop);

	await openProduct(shop, 1001);
	await expect(shop.locator('#input-frenet-postcode')).toBeVisible();
	await openSettings(page, token);
	await expect(page.locator('#frenet-simulator-off')).toBeHidden();
	await page.locator('#input-simulator').selectOption('0');
	await expect(page.locator('#frenet-simulator-off')).toBeVisible();
	await expect(page.locator('#frenet-simulator-off')).toContainText(SIMULATOR_OFF);
	await page.locator('#input-simulator').selectOption('1');
	await expect(page.locator('#frenet-simulator-off')).toBeHidden();
	await page.locator('#input-simulator').selectOption('0');
	expect((await saveSettings(page)).success).toBeTruthy();
	await openSettings(page, token);
	await expect(page.locator('#frenet-simulator-off')).toBeVisible();
	await page.screenshot({ path: testInfo.outputPath('simulator-off-settings.png'), fullPage: true });
	await shop.locator('#input-frenet-postcode').fill('20040-020');

	const answered = shop.waitForResponse((response) => response.request().method() === 'POST' && route('extension/opencartfrenetv4/shipping/frenet', 'quote').test(response.url()));

	await shop.locator('#input-frenet-postcode').press('Enter');
	expect(await (await answered).json()).toEqual({ disabled: true });
	await expect(shop.locator('#frenet-simulator')).toHaveCount(0);
	await shop.screenshot({ path: testInfo.outputPath('simulator-off.png'), fullPage: true });
	await openProduct(shop, 1001);
	await expect(shop.locator('#frenet-simulator')).toHaveCount(0);

	const response = await shop.request.post(SIMULATOR_ROUTE, { form: SIMULATOR_FORM });

	expect(await response.json()).toEqual({ disabled: true });
	expect([...errors, ...shop_errors]).toEqual([]);
});

test('@simulator-units sends the product page to Frenet in kilograms and centimetres, also without unit classes', async ({ page }, testInfo) => {
	const errors = watch(page);

	await login(page);

	for (const [product_id, expected] of Object.entries(SIMULATOR_UNITS)) {
		await test.step(`Product ${product_id}`, async () => {
			const sent = readRequests().length;

			await openProduct(page, product_id);
			await simulate(page, '20040-020', '1');
			await expect(page.locator('#frenet-simulator-result tr')).not.toHaveCount(0);
			await expect.poll(() => readRequests().length).toBeGreaterThan(sent);
			await page.screenshot({ path: testInfo.outputPath(`simulator-units-${product_id}.png`), fullPage: true });

			const request = readRequests().at(-1);

			expect(request.headers.token).toBe('simulator-units');
			expect(request.body.ShippingItemArray).toEqual([expected]);
		});
	}

	expect(errors).toEqual([]);
});

test('@simulator-variant quotes a variant as the cart button adds it to the cart', async ({ page }, testInfo) => {
	const errors = watch(page);

	await login(page);
	await loginCustomer(page);
	await openProduct(page, 1006);
	await simulate(page, '20040-020', '1');
	await expect(page.locator('#frenet-simulator-result tr')).not.toHaveCount(0);
	await page.screenshot({ path: testInfo.outputPath('simulator-variant.png'), fullPage: true });

	const added = await page.request.post('index.php?route=checkout/cart|add', { form: { product_id: '1006', quantity: '1' } });

	expect((await added.json()).success).toBeTruthy();

	await openCheckout(page);

	const block = await showShippingMethods(page);

	await expect(block.frenet.first()).toBeAttached({ timeout: 60000 });

	const bodies = readRequests().filter((request) => request.headers.token === 'simulator-variant').map((request) => JSON.stringify(request.body));

	expect(bodies).toHaveLength(2);
	expect(new Set(bodies).size).toBe(1);
	expect(errors).toEqual([]);
});

const VIRTUAL_FEE = { name: 'Order processing fee', amount: '$4.90' };
const VIRTUAL_FEE_EBOOK = 1002;
const VIRTUAL_FEE_SHIRT = 1001;

const CORE_ORDER_MAIL_WARNING = 'catalog/controller/mail/order.php';

const placeOrder = async (page) => {
	const confirmed = page.waitForResponse((response) => /\/payment\/[a-z_]+[.|]confirm/.test(response.url()));

	await page.locator('#button-confirm').click();

	const body = await (await confirmed).text().catch(() => '');

	if (body.includes(CORE_ORDER_MAIL_WARNING) && body.includes('"redirect"')) {
		await page.goto('index.php?route=checkout/success');
	}

	await expect(page).toHaveURL(/checkout\/success/, { timeout: 60000 });
};

const cartTotals = async (page) => {
	await page.goto('index.php?route=checkout/cart');
	await page.waitForLoadState('networkidle');

	return page.locator('#content').innerText();
};

test('@virtual-fee-settings turns the virtual products fee on only with an amount and installs the Frenet total', async ({ page }, testInfo) => {
	const errors = watch(page);
	const token = await login(page);

	await test.step('The fee turned on without an amount is refused on the amount field', async () => {
		await openSettings(page, token);
		await page.locator('#input-virtual-fee').selectOption('1');
		await page.locator('#input-virtual-fee-amount').fill('');

		const json = await saveSettings(page);

		expect(json.error.virtual_fee_amount).toBe('The fee amount must be greater than zero, such as 4.90.');
		await expect(page.locator('#input-virtual-fee-amount')).toHaveClass(/is-invalid/);
		await expect(page.locator('#error-virtual-fee-amount')).toHaveText('The fee amount must be greater than zero, such as 4.90.');
		await page.screenshot({ path: testInfo.outputPath('virtual-fee-invalid.png'), fullPage: true });
	});

	await test.step('The fee of 4,90 is saved, shown as 4.90, and the Frenet total is installed once', async () => {
		await openSettings(page, token);
		await page.locator('#input-virtual-fee').selectOption('1');
		await page.locator('#input-virtual-fee-amount').fill('4,90');

		const json = await saveSettings(page);

		expect(json.success).toContain('Frenet - virtual products fee');
		await expect(page.locator('#input-virtual-fee-amount')).toHaveValue('4.90');
		await page.screenshot({ path: testInfo.outputPath('virtual-fee-settings.png'), fullPage: true });

		const again = await saveSettings(page);

		expect(again.success).not.toContain('Frenet - virtual products fee');
		await openSettings(page, token);
		await expect(page.locator('#input-virtual-fee')).toHaveValue('1');
		await expect(page.locator('#input-virtual-fee-amount')).toHaveValue('4.90');
		await expect(page.locator('#input-virtual-fee-amount')).toHaveAttribute('placeholder', '4.90');
		await expect(page.locator('#input-virtual-fee-name')).toHaveAttribute('placeholder', VIRTUAL_FEE.name);
	});

	await test.step('Extensions > Order Totals lists the Frenet total, which links to the Frenet settings', async () => {
		await page.goto(`admin/index.php?route=marketplace/extension&type=total&user_token=${token}`);

		const row = page.locator('#extension tr', { hasText: 'Frenet - virtual products fee' });

		await expect(row).toHaveCount(1);
		await row.locator('a.btn-primary').click();
		await expect(page.locator('#frenet-total-settings a')).toHaveAttribute('href', /route=extension(\/|%2F)opencartfrenetv4(\/|%2F)shipping(\/|%2F)frenet/);
		await page.screenshot({ path: testInfo.outputPath('virtual-fee-total.png'), fullPage: true });
	});

	expect(errors).toEqual([]);
});

const chooseFirstFrenetRate = async (page, testInfo, shot) => {
	const block = await showShippingMethods(page);

	await expect(block.frenet).toHaveCount(2, { timeout: 60000 });

	const rates = (await block.frenet.allInnerTexts()).map((text) => text.trim());
	const modal = (await page.locator('#button-shipping-methods').count()) > 0;

	if (modal) await page.locator('#modal-shipping .btn-close').click();

	const name = modal ? await chooseInModal(page, 2, testInfo, shot) : await chooseInSelect(page, 2, testInfo, shot);

	return { rates, name };
};

test('@virtual-fee-mixed charges the fee once in its own total line of a cart with a Frenet rate and a product that is not shipped', async ({ page }, testInfo) => {
	const errors = watch(page);

	await login(page);
	await startCheckout(page, [[VIRTUAL_FEE_SHIRT, 1], [VIRTUAL_FEE_EBOOK, 1]]);

	const { rates, name } = await chooseFirstFrenetRate(page, testInfo, 'virtual-fee-mixed');

	expect(rates[0]).toMatch(/^PAC - 7 dia\(s\)( - |\s+)\$25\.90$/);
	expect(rates[1]).toMatch(/^SEDEX - 3 dia\(s\)( - |\s+)\$42\.50$/);

	await choosePayment(page);

	const confirm = page.locator('#checkout-confirm');

	await expect(confirm).toContainText(name);
	await expect(confirm).toContainText('$25.90');
	await expect(confirm).toContainText(/Order processing fee\s+\$4\.90/);
	expect((await confirm.innerText()).split(VIRTUAL_FEE.name)).toHaveLength(2);
	await page.screenshot({ path: testInfo.outputPath('virtual-fee-mixed-confirm.png'), fullPage: true });
	await placeOrder(page);
	expect(errors).toEqual([]);
});

test('@virtual-fee-virtual charges the fee once in the totals of a cart without shipped products', async ({ page }, testInfo) => {
	const errors = watch(page);

	await login(page);
	await loginCustomer(page);

	const added = await page.request.post('index.php?route=checkout/cart|add', { form: { product_id: String(VIRTUAL_FEE_EBOOK), quantity: '1' } });

	expect(added.ok()).toBeTruthy();

	const totals = await cartTotals(page);

	expect(totals.split(VIRTUAL_FEE.name)).toHaveLength(2);
	expect(totals).toMatch(/Order processing fee\s+\$4\.90/);
	await page.screenshot({ path: testInfo.outputPath('virtual-fee-cart.png'), fullPage: true });

	await page.goto('index.php?route=checkout/checkout');
	await expect(page.locator('#input-shipping-address')).toHaveCount(0);

	const address = page.locator('#input-payment-address');

	if ((await address.count()) && (await address.inputValue()) === '') {
		const saved = page.waitForResponse(route('checkout/payment_address', 'address'));

		await address.selectOption({ index: 1 });
		await saved;
	}

	await choosePayment(page, 'bank_transfer');
	await expect(page.locator('#checkout-confirm')).toContainText(/Order processing fee\s+\$4\.90/);
	await page.screenshot({ path: testInfo.outputPath('virtual-fee-virtual.png'), fullPage: true });
	await placeOrder(page);
	expect(errors).toEqual([]);
});

test('@virtual-fee-coupon keeps the fee with a free shipping coupon, which discounts only the shipping, and with a discount coupon', async ({ page }, testInfo) => {
	const errors = watch(page);

	await login(page);
	await loginCustomer(page);

	await test.step('The free shipping coupon keeps the fee of the cart with the e-book only', async () => {
		const added = await page.request.post('index.php?route=checkout/cart|add', { form: { product_id: String(VIRTUAL_FEE_EBOOK), quantity: '1' } });

		expect(added.ok()).toBeTruthy();

		await applyCoupon(page, 'FRETEGRATIS');
		expect(await cartTotals(page)).toMatch(/Order processing fee\s+\$4\.90/);
		await page.screenshot({ path: testInfo.outputPath('virtual-fee-coupon-free.png'), fullPage: true });
	});

	await test.step('The discount coupon keeps the fee of the cart with the e-book only', async () => {
		await applyCoupon(page, 'FRENET10');
		expect(await cartTotals(page)).toMatch(/Order processing fee\s+\$4\.90/);
		await page.screenshot({ path: testInfo.outputPath('virtual-fee-coupon-discount.png'), fullPage: true });
	});

	await test.step('The free shipping coupon discounts only the Frenet rate of the cart with the shirt and the e-book', async () => {
		const shirt = await page.request.post('index.php?route=checkout/cart|add', { form: { product_id: String(VIRTUAL_FEE_SHIRT), quantity: '1' } });

		expect(shirt.ok()).toBeTruthy();

		await applyCoupon(page, 'FRETEGRATIS');
		await openCheckout(page);

		const { name } = await chooseFirstFrenetRate(page, testInfo, 'virtual-fee-coupon-mixed');

		await choosePayment(page);

		const confirm = page.locator('#checkout-confirm');

		await expect(confirm).toContainText(name);
		await expect(confirm).toContainText(/Order processing fee\s+\$4\.90/);
		expect(await confirm.innerText()).not.toContain('$30.80');
		await page.screenshot({ path: testInfo.outputPath('virtual-fee-coupon-mixed-confirm.png'), fullPage: true });
		await placeOrder(page);
	});

	expect(errors).toEqual([]);
});

test('@virtual-fee-off charges no fee once it is turned off', async ({ page }, testInfo) => {
	const errors = watch(page);

	await login(page);
	await loginCustomer(page);

	const added = await page.request.post('index.php?route=checkout/cart|add', { form: { product_id: String(VIRTUAL_FEE_EBOOK), quantity: '1' } });

	expect(added.ok()).toBeTruthy();
	expect(await cartTotals(page)).not.toContain(VIRTUAL_FEE.name);

	const shirt = await page.request.post('index.php?route=checkout/cart|add', { form: { product_id: String(VIRTUAL_FEE_SHIRT), quantity: '1' } });

	expect(shirt.ok()).toBeTruthy();
	await openCheckout(page);

	const block = await showShippingMethods(page);

	await expect(block.frenet).toHaveCount(2, { timeout: 60000 });

	for (const text of await block.frenet.allInnerTexts()) expect(text).not.toContain(VIRTUAL_FEE.name);

	await page.screenshot({ path: testInfo.outputPath('virtual-fee-off.png'), fullPage: true });
	expect(errors).toEqual([]);
});

const PACKAGES_NOTEBOOK = 1008;
const PACKAGES_SACK = 1009;
const PACKAGES_FRIDGE = 1010;

const rate = (title, price) => new RegExp(`^${title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(?: -)? ${price.replace(/[$.]/g, '\\$&')}$`);

const frenetRates = async (page, products, count, testInfo, shot) => {
	await startCheckout(page, products);

	const block = await showShippingMethods(page);

	await expect(block.frenet).toHaveCount(count, { timeout: 60000 });
	await page.screenshot({ path: testInfo.outputPath(`${shot}.png`), fullPage: true });

	return (await block.frenet.allInnerTexts()).map((text) => text.replace(/\s+/g, ' ').trim());
};

const expectRates = (rates, expected) => {
	expect(rates).toHaveLength(expected.length);
	expected.forEach(([title, price], index) => expect(rates[index]).toMatch(rate(title, price)));
};

const sentSince = (count, token) => readRequests().slice(count).filter((request) => request.headers.token === token).map((request) => request.body);

const weights = (bodies) => bodies.map((body) => Math.round(body.ShippingItemArray.reduce((total, line) => total + line.Weight * line.Quantity, 0) * 1000) / 1000);

const heaviestFirst = (values) => [...values].sort((first, second) => second - first);

test('@packages-off quotes a cart over 30 kg whole while the package split is off', async ({ page }, testInfo) => {
	const errors = watch(page);
	const sent = readRequests().length;

	await login(page);

	const rates = await frenetRates(page, [[PACKAGES_NOTEBOOK, 3]], 1, testInfo, 'packages-off');

	expectRates(rates, [['Jadlog - 4 dia(s)', '$95.00']]);
	expect(weights(sentSince(sent, 'packages'))).toEqual([45]);
	expect(errors).toEqual([]);
});

test('@packages-settings turns the package split on and keeps its numbers valid', async ({ page }, testInfo) => {
	const errors = watch(page);
	const token = await login(page);

	await test.step('A weight of zero goes back to 30 kg with a message and a blank quantity to 5000', async () => {
		await openSettings(page, token);
		await page.locator('#input-package-split').selectOption('1');
		await page.locator('#input-package-max-weight').fill('0');
		await page.locator('#input-max-unit-quantity').fill('');

		const json = await saveSettings(page);

		expect(json.success).toContain('Maximum package weight (kg) must be greater than zero: 30 used.');
		expect(json.success).not.toContain('Maximum quantity per line');
		await expect(page.locator('#input-package-max-weight')).toHaveValue('30');
		await expect(page.locator('#input-max-unit-quantity')).toHaveValue('5000');
		await page.screenshot({ path: testInfo.outputPath('packages-settings-defaults.png'), fullPage: true });
	});

	await test.step('A package over 30 kg is saved with the warning of the Correios limit', async () => {
		await page.locator('#input-package-max-weight').fill('40');

		const json = await saveSettings(page);

		expect(json.success).toContain('The maximum package weight is over 30 kg, the Correios limit: heavier packages get no PAC or SEDEX.');
		await page.screenshot({ path: testInfo.outputPath('packages-settings-over.png'), fullPage: true });
	});

	await test.step('30 kg is saved without warning and the settings keep the split on', async () => {
		await page.locator('#input-package-max-weight').fill('30');

		const json = await saveSettings(page);

		expect(json.success).not.toContain('Correios limit');
		await openSettings(page, token);
		await expect(page.locator('#input-package-split')).toHaveValue('1');
		await expect(page.locator('#input-package-max-weight')).toHaveValue('30');
		await expect(page.locator('#input-max-unit-quantity')).toHaveValue('5000');
		await page.screenshot({ path: testInfo.outputPath('packages-settings.png'), fullPage: true });
	});

	expect(errors).toEqual([]);
});

test('@packages-split quotes a cart of 45 kg in packages of 30 and 15 kg, in the simulator and at checkout', async ({ page }, testInfo) => {
	const errors = watch(page);
	const expected = [['PAC - 7 dia(s)', '$65.00'], ['SEDEX - 6 dia(s)', '$130.00'], ['Jadlog - 4 dia(s)', '$95.00']];
	let simulated = [];

	await login(page);

	await test.step('The simulator of 3 notebooks sums Correios over the packages and keeps Jadlog of the whole cart', async () => {
		const sent = readRequests().length;

		await openProduct(page, PACKAGES_NOTEBOOK);
		await simulate(page, '20040-020', '3');

		simulated = await simulatedRates(page);

		expect(simulated).toEqual(expected.map(([title, price]) => [title, price]));

		const bodies = sentSince(sent, 'packages');

		expect(heaviestFirst(weights(bodies))).toEqual([45, 30, 15]);
		expect(heaviestFirst(bodies.map((body) => body.ShipmentInvoiceValue))).toEqual([300, 200, 100]);
		await page.screenshot({ path: testInfo.outputPath('packages-simulator.png'), fullPage: true });
	});

	await test.step('The checkout of the same cart offers the same rates with the same quotes', async () => {
		const sent = readRequests().length;
		const rates = await frenetRates(page, [[PACKAGES_NOTEBOOK, 3]], 3, testInfo, 'packages-checkout');

		expectRates(rates, expected);
		expect(heaviestFirst(weights(sentSince(sent, 'packages')))).toEqual([45, 30, 15]);
	});

	await test.step('Another visit to the checkout takes the packages from the cache', async () => {
		const sent = readRequests().length;

		await openCheckout(page);

		const block = await showShippingMethods(page);

		await expect(block.frenet).toHaveCount(3, { timeout: 60000 });
		expectRates((await block.frenet.allInnerTexts()).map((text) => text.replace(/\s+/g, ' ').trim()), expected);
		expect(sentSince(sent, 'packages')).toHaveLength(0);
	});

	await test.step('The order is placed with the PAC of the packages', async () => {
		const modal = (await page.locator('#button-shipping-methods').count()) > 0;

		if (modal) await page.locator('#modal-shipping .btn-close').click();

		const name = modal ? await chooseInModal(page, 3, testInfo, 'packages-pac') : await chooseInSelect(page, 3, testInfo, 'packages-pac');

		expect(name).toContain('PAC');
		await choosePayment(page);
		await expect(page.locator('#checkout-confirm')).toContainText('$65.00');
		await page.screenshot({ path: testInfo.outputPath('packages-confirm.png'), fullPage: true });
		await placeOrder(page);
	});

	expect(errors).toEqual([]);
});

test('@packages-missing leaves out PAC when one package has no PAC', async ({ page }, testInfo) => {
	const errors = watch(page);
	const sent = readRequests().length;

	await login(page);

	const rates = await frenetRates(page, [[PACKAGES_SACK, 13]], 2, testInfo, 'packages-missing');

	expectRates(rates, [['SEDEX - 6 dia(s)', '$177.00'], ['Jadlog - 4 dia(s)', '$108.50']]);
	expect(heaviestFirst(weights(sentSince(sent, 'packages')))).toEqual([58.5, 27, 4.5]);
	expect(errors).toEqual([]);
});

test('@packages-heavy quotes the cart whole when one unit is heavier than the package', async ({ page }, testInfo) => {
	const errors = watch(page);
	const sent = readRequests().length;

	await login(page);

	const rates = await frenetRates(page, [[PACKAGES_FRIDGE, 1], [PACKAGES_NOTEBOOK, 1]], 1, testInfo, 'packages-heavy');

	expectRates(rates, [['Jadlog - 4 dia(s)', '$100.00']]);
	expect(weights(sentSince(sent, 'packages'))).toEqual([50]);
	expect(errors).toEqual([]);
});

test('@packages-quantity quotes a line with at most the maximum quantity and the simulator refuses more', async ({ page }, testInfo) => {
	const errors = watch(page);

	await login(page);

	await test.step('The simulator refuses 3 notebooks without asking Frenet', async () => {
		const sent = readRequests().length;

		await openProduct(page, PACKAGES_NOTEBOOK);
		await simulate(page, '20040-020', '3');
		await expect(page.locator('#frenet-simulator-result .alert-danger')).toHaveText('The largest quantity to estimate the shipping is 2.');
		await expect(page.locator('#input-quantity')).toHaveClass(/is-invalid/);
		await page.screenshot({ path: testInfo.outputPath('packages-quantity-simulator.png'), fullPage: true });
		expect(sentSince(sent, 'packages')).toHaveLength(0);
	});

	await test.step('The cart of 3 notebooks is quoted with 2, in one quote of 30 kg', async () => {
		const sent = readRequests().length;
		const rates = await frenetRates(page, [[PACKAGES_NOTEBOOK, 3]], 3, testInfo, 'packages-quantity');

		expectRates(rates, [['PAC - 7 dia(s)', '$40.00'], ['SEDEX - 6 dia(s)', '$80.00'], ['Jadlog - 4 dia(s)', '$80.00']]);

		const bodies = sentSince(sent, 'packages');

		expect(bodies.map((body) => body.ShippingItemArray[0].Quantity)).toEqual([2]);
		expect(bodies.map((body) => body.ShipmentInvoiceValue)).toEqual([200]);
	});

	expect(errors).toEqual([]);
});

test('@packages-messages shows the messages of the Frenet API in the rate names, joined over the packages', async ({ page }, testInfo) => {
	const errors = watch(page);
	const expected = [['PAC - 7 dia(s) (Área de risco; Entrega aos sábados)', '$65.00'], ['SEDEX - 6 dia(s) (Área de risco)', '$130.00'], ['Jadlog - 4 dia(s) (Coleta em 2 dias úteis)', '$95.00']];

	await login(page);

	await test.step('The simulator of one notebook shows the message of each rate', async () => {
		await openProduct(page, PACKAGES_NOTEBOOK);
		await simulate(page, '20040-020', '1');
		expect(await simulatedRates(page)).toEqual([['PAC - 7 dia(s) (Entrega aos sábados)', '$25.00'], ['SEDEX - 3 dia(s) (Área de risco)', '$50.00'], ['Jadlog - 4 dia(s) (Coleta em 2 dias úteis)', '$65.00']]);
	});

	await test.step('The simulator of 3 notebooks joins the messages of the packages', async () => {
		await simulate(page, '20040-020', '3');
		expect(await simulatedRates(page)).toEqual(expected);
		await page.screenshot({ path: testInfo.outputPath('packages-messages-simulator.png'), fullPage: true });
	});

	await test.step('The checkout shows the same names', async () => {
		expectRates(await frenetRates(page, [[PACKAGES_NOTEBOOK, 3]], 3, testInfo, 'packages-messages'), expected);
	});

	expect(errors).toEqual([]);
});

test('@packages-busy leaves out Correios when a package gets 429 in every attempt', async ({ page }, testInfo) => {
	const errors = watch(page);
	const sent = readRequests().length;

	await login(page);

	const rates = await frenetRates(page, [[PACKAGES_NOTEBOOK, 3]], 1, testInfo, 'packages-busy');

	expectRates(rates, [['Jadlog - 4 dia(s)', '$95.00']]);
	const sentWeights = heaviestFirst(weights(sentSince(sent, 'packages-busy')));
	const refused = sentWeights.filter((weight) => weight === 15);

	expect(sentWeights.filter((weight) => weight !== 15)).toEqual([45, 30]);
	expect(refused.length).toBeGreaterThanOrEqual(3);
	expect(refused.length % 3).toBe(0);
	expect(errors).toEqual([]);
});

test('@packages-simulator-limit counts each quote of a split simulation in the limit per IP', async ({ page }, testInfo) => {
	const errors = watch(page);
	const sent = readRequests().length;
	const form = { product_id: String(PACKAGES_NOTEBOOK), quantity: '3', postcode: '20040-020' };

	await openProduct(page, PACKAGES_NOTEBOOK);

	const statuses = [];

	for (let quote = 1; quote <= 2; quote++) {
		statuses.push((await page.request.post(SIMULATOR_ROUTE, { form })).status());
	}

	expect(statuses).toEqual([200, 200]);

	const response = await simulate(page, '20040-020', '3');

	expect(response.status()).toBe(429);
	await expect(page.locator('#frenet-simulator-result .alert-danger')).toHaveText(SIMULATOR_LIMIT);
	await page.locator('#frenet-simulator').screenshot({ path: testInfo.outputPath('packages-simulator-limit.png') });
	expect(sentSince(sent, 'packages')).toHaveLength(6);
	expect(errors).toEqual([]);
});

const AFFILIATE = 'E2EAFFILIATE';
const TRACKING_CODE = 'AA123456789BR';
const TRACKING_LINK = 'https://rastreio.frenet.com.br/COR/AA123456789BR';
const TRACKING_QUERY_LINK = 'https://rastreio.frenet.com.br/rastreio?codigo=AA123456789BR&transportadora=JAD';
const TRACKING_NEW_CODE = 'BB987654321BR';
const ORDER_SCRIPT = 'frenet-e2e-order.php';

const orderData = async (page, app, orderId) => {
	const body = await (await page.request.get(`${ORDER_SCRIPT}?app=${app}&order_id=${orderId}`)).text();

	try {
		return JSON.parse(body);
	} catch {
		throw new Error(`${ORDER_SCRIPT} answered for the ${app} order ${orderId}: ${body}`);
	}
};

const adminOrder = (token, orderId) => `admin/index.php?route=sale/order|info&order_id=${orderId}&user_token=${token}`;

const openAdminOrder = async (page, token, orderId) => {
	await page.goto(adminOrder(token, orderId));
	await expect(page.locator('#frenet-tracking')).toBeVisible();
	await expect(page.locator('#frenet-tracking-help')).toBeVisible();
};

const saveTracking = async (page, code, url, notify = false) => {
	const panel = page.locator('#frenet-tracking');
	const calls = [];
	const listener = (request) => {
		if (/route=sale(\/|%2F)order(\||%7C|\.)call/.test(request.url())) calls.push(new URLSearchParams(request.postData() || ''));
	};

	await panel.locator('#input-frenet-tracking-code').fill(code);
	await panel.locator('#input-frenet-tracking-url').fill(url);
	await panel.locator('#input-frenet-tracking-notify').setChecked(notify);
	page.on('request', listener);
	await panel.locator('#button-frenet-tracking').click();
	await expect(panel.locator('#frenet-tracking-alert .alert-dismissible')).toHaveCount(1);
	await expect(panel.locator('#button-frenet-tracking')).toBeEnabled();
	page.off('request', listener);

	for (const params of calls) expect(params.get('override'), 'the history skips the anti-fraud check').toBe('1');

	return panel.locator('#frenet-tracking-alert .alert-dismissible');
};

const expectTracking = async (page, orderId, code, url) => {
	for (const app of ['admin', 'catalog']) {
		const data = await orderData(page, app, orderId);

		if (code === null) {
			expect(data.keys, `${app} getOrder() without tracking`).toEqual([]);
		} else {
			expect(data.order.frenet_tracking_code, `${app} getOrder() code`).toBe(code);
			expect(data.order.frenet_tracking_url, `${app} getOrder() link`).toBe(url);
		}

		expect(data.affiliate_tracking, 'order.tracking of the affiliate').toBe(AFFILIATE);
		if ('tracking' in data.order) expect(data.order.tracking, `${app} getOrder() tracking of the affiliate`).toBe(AFFILIATE);
	}
};

const openAccountOrder = async (page, orderId) => {
	await page.goto('index.php?route=common/home');

	const href = await page.locator('a[href*="route=account/order"]').first().getAttribute('href');
	const url = new URL(href.replace(/&amp;/g, '&'), page.url());

	url.searchParams.set('route', 'account/order|info');
	url.searchParams.set('order_id', String(orderId));
	await page.goto(url.toString());
	await expect(page.locator('#content')).toContainText(String(orderId));
};

const expectAccountTracking = async (page, orderId, code, url) => {
	await openAccountOrder(page, orderId);

	if (code === null) {
		await expect(page.locator('#frenet-tracking')).toHaveCount(0);

		return;
	}

	await expect(page.locator('#frenet-tracking-code')).toHaveText(code);

	if (url) {
		await expect(page.locator('#frenet-tracking-url')).toHaveAttribute('href', url);
	} else {
		await expect(page.locator('#frenet-tracking-url')).toHaveCount(0);
	}
};

const loginStaff = async (browser, testInfo, name) => {
	const context = await browser.newContext({ baseURL: testInfo.project.use.baseURL });
	const page = await context.newPage();

	await page.goto('admin/');
	await page.locator('input[name=username]').fill(name);
	await page.locator('input[name=password]').fill(name);
	await page.locator('button[type=submit]').click();
	await expect(page).toHaveURL(/user_token=/);

	return { context, page, token: new URL(page.url()).searchParams.get('user_token') };
};

test('@tracking-order saves the Frenet tracking code and link on the order screen, adds them to getOrder() and shows them in My account', async ({ page, browser }, testInfo) => {
	const errors = watch(page);
	const token = await login(page);
	let orderId = 0;
	let statusId = '';

	await test.step('The customer places an order with Frenet shipping', async () => {
		await checkout(page, 1, testInfo);

		const found = await (await page.request.get(`${ORDER_SCRIPT}?action=find&email=${encodeURIComponent(CUSTOMER.email)}`)).json();

		orderId = found.order_id;
		expect(orderId).toBeGreaterThan(1);
		await page.request.get(`${ORDER_SCRIPT}?action=affiliate&order_id=${orderId}&tracking=${AFFILIATE}`);
		statusId = String((await orderData(page, 'admin', orderId)).order.order_status_id);
	});

	await test.step('The new order editor has no tracking panel', async () => {
		await page.goto(`admin/index.php?route=sale/order|info&user_token=${token}`);
		await expect(page.locator('#content')).toBeVisible();
		await expect(page.locator('#frenet-tracking')).toHaveCount(0);
	});

	await openAdminOrder(page, token, orderId);
	await page.locator('#frenet-tracking').screenshot({ path: testInfo.outputPath('tracking-empty.png') });

	await test.step('Scenario 4: a link without a code or without https:// and a code with a space are refused and nothing is saved', async () => {
		await expect(await saveTracking(page, '', TRACKING_LINK)).toHaveClass(/alert-danger/);
		await expect(page.locator('#error-frenet-tracking-url')).toHaveText('Enter the tracking code to save the link.');
		await expect(await saveTracking(page, TRACKING_CODE, 'http://rastreio.frenet.com.br/AA123456789BR')).toHaveClass(/alert-danger/);
		await expect(page.locator('#error-frenet-tracking-url')).toContainText('https://');
		await expect(await saveTracking(page, 'AA 123', '')).toHaveClass(/alert-danger/);
		await expect(page.locator('#error-frenet-tracking-code')).toContainText('letters and numbers');
		await page.screenshot({ path: testInfo.outputPath('tracking-errors.png'), fullPage: true });
		await expectTracking(page, orderId, null);
	});

	await test.step('Scenarios 1, 2, 6 and 8: the code and the link are saved, notified in the history without changing the status and added to getOrder()', async () => {
		await expect(await saveTracking(page, TRACKING_CODE, TRACKING_LINK, true)).toHaveClass(/alert-success/);
		await expect(page.locator('#history')).toContainText(`Frenet tracking code: ${TRACKING_CODE}`);
		await page.screenshot({ path: testInfo.outputPath('tracking-saved.png'), fullPage: true });
		await expectTracking(page, orderId, TRACKING_CODE, TRACKING_LINK);

		const data = await orderData(page, 'admin', orderId);

		expect(data.last_history.notify).toBe('1');
		expect(String(data.last_history.order_status_id)).toBe(statusId);
		expect(String(data.order.order_status_id)).toBe(statusId);
		expect(data.last_history.comment).toBe(`Frenet tracking code: ${TRACKING_CODE}\nTracking link: ${TRACKING_LINK}`);
	});

	await test.step('Scenario 5: the customer sees the code and the link in My account', async () => {
		await expectAccountTracking(page, orderId, TRACKING_CODE, TRACKING_LINK);
		await page.screenshot({ path: testInfo.outputPath('tracking-account.png'), fullPage: true });
	});

	await test.step('A link with a query keeps its ampersands in getOrder(), the history, My account and a second save', async () => {
		await openAdminOrder(page, token, orderId);
		await expect(await saveTracking(page, TRACKING_CODE, TRACKING_QUERY_LINK)).toHaveClass(/alert-success/);
		await expect(page.locator('#history')).toContainText(`Tracking link: ${TRACKING_QUERY_LINK}`);
		expect((await orderData(page, 'admin', orderId)).last_history.comment, 'the history and its e-mail keep the ampersand').toBe(`Frenet tracking code: ${TRACKING_CODE}\nTracking link: ${TRACKING_QUERY_LINK}`);
		await expectTracking(page, orderId, TRACKING_CODE, TRACKING_QUERY_LINK);
		await openAdminOrder(page, token, orderId);
		await expect(page.locator('#input-frenet-tracking-url')).toHaveValue(TRACKING_QUERY_LINK);
		await expect(await saveTracking(page, TRACKING_CODE, TRACKING_QUERY_LINK)).toHaveClass(/alert-success/);
		await expectTracking(page, orderId, TRACKING_CODE, TRACKING_QUERY_LINK);
		await expectAccountTracking(page, orderId, TRACKING_CODE, TRACKING_QUERY_LINK);
		await openAdminOrder(page, token, orderId);
		await expect(await saveTracking(page, TRACKING_CODE, TRACKING_LINK)).toHaveClass(/alert-success/);
	});

	await test.step('Scenarios 3 and 7: changing to a code without a link empties the link', async () => {
		await openAdminOrder(page, token, orderId);
		await expect(page.locator('#input-frenet-tracking-code')).toHaveValue(TRACKING_CODE);
		await expect(page.locator('#input-frenet-tracking-url')).toHaveValue(TRACKING_LINK);
		await expect(await saveTracking(page, TRACKING_NEW_CODE, '')).toHaveClass(/alert-success/);
		await expectTracking(page, orderId, TRACKING_NEW_CODE, '');
		expect((await orderData(page, 'admin', orderId)).last_history.notify).toBe('0');
		await expectAccountTracking(page, orderId, TRACKING_NEW_CODE, '');
	});

	await test.step('Scenario 7: clearing the code removes the code and the link', async () => {
		await openAdminOrder(page, token, orderId);
		await expect(await saveTracking(page, '', '')).toHaveClass(/alert-success/);
		await expectTracking(page, orderId, null);
		await expect(page.locator('#history')).toContainText('Frenet tracking code removed.');
		await expectAccountTracking(page, orderId, null);
		await openAdminOrder(page, token, orderId);
		await expect(page.locator('#input-frenet-tracking-code')).toHaveValue('');
		await expect(await saveTracking(page, TRACKING_CODE, TRACKING_LINK)).toHaveClass(/alert-success/);
	});

	await test.step('A history the store refuses keeps the saved code and warns', async () => {
		await page.route(/route=sale(\/|%2F)order(\||%7C|\.)call/, (call) => call.fulfill({ contentType: 'application/json', body: JSON.stringify({ error: 'E2E history refused' }) }));

		const alert = await saveTracking(page, TRACKING_NEW_CODE, '');

		await expect(alert).toHaveClass(/alert-warning/);
		await expect(alert).toContainText('The tracking was saved, but the order history was not added: E2E history refused');
		await page.unroute(/route=sale(\/|%2F)order(\||%7C|\.)call/);
		await expectTracking(page, orderId, TRACKING_NEW_CODE, '');
		expect((await orderData(page, 'admin', orderId)).last_history.comment).not.toContain(TRACKING_NEW_CODE);
	});

	await test.step('An active anti-fraud extension does not change the status of a processing order', async () => {
		const fraud = await (await page.request.get(`${ORDER_SCRIPT}?action=fraud&order_id=${orderId}`)).json();

		await openAdminOrder(page, token, orderId);
		await expect(await saveTracking(page, TRACKING_CODE, TRACKING_LINK)).toHaveClass(/alert-success/);

		const data = await orderData(page, 'admin', orderId);

		expect(String(data.order.order_status_id)).toBe(String(fraud.processing));
		expect(String(data.last_history.order_status_id)).toBe(String(fraud.processing));
		expect(data.last_history.comment).toContain(TRACKING_CODE);
		await page.request.get(`${ORDER_SCRIPT}?action=fraud_off`);
	});

	await test.step('Only users who can modify orders save the tracking, even without access to the Frenet extension', async () => {
		for (const [name, modify] of [['e2e-orders', 1], ['e2e-viewer', 0]]) {
			await page.request.get(`${ORDER_SCRIPT}?action=user&name=${name}&modify=${modify}`);

			const staff = await loginStaff(browser, testInfo, name);

			await openAdminOrder(staff.page, staff.token, orderId);

			if (modify) {
				await expect(await saveTracking(staff.page, TRACKING_NEW_CODE, TRACKING_LINK)).toHaveClass(/alert-success/);
				await expect(staff.page.locator('#history')).toContainText(`Frenet tracking code: ${TRACKING_NEW_CODE}`);
				await expectTracking(page, orderId, TRACKING_NEW_CODE, TRACKING_LINK);
			} else {
				await expect(staff.page.locator('#input-frenet-tracking-code')).toHaveAttribute('readonly', /.*/);
				await expect(staff.page.locator('#button-frenet-tracking')).toHaveCount(0);
				await staff.page.locator('#frenet-tracking').screenshot({ path: testInfo.outputPath('tracking-viewer.png') });

				const history = (await staff.page.locator('#frenet-tracking').getAttribute('data-history')).replace(/&amp;/g, '&');
				const refused = await staff.page.request.post(new URL(history, staff.page.url()).toString(), { form: { frenet_tracking: '1', frenet_tracking_code: 'VIEWER1', frenet_tracking_url: '' } });

				expect((await refused.json()).error.warning).toBe('Warning: you do not have permission to modify orders.');
				await expectTracking(page, orderId, TRACKING_NEW_CODE, TRACKING_LINK);
			}

			await staff.context.close();
		}

		await openAdminOrder(page, token, orderId);
		await expect(await saveTracking(page, TRACKING_CODE, TRACKING_LINK)).toHaveClass(/alert-success/);
	});

	await test.step('An order without shipping hides the panel, unless it still has a code to remove', async () => {
		const shipping = await (await page.request.get(`${ORDER_SCRIPT}?action=shipping&order_id=${orderId}`)).json();
		const setShipping = (values) => page.request.get(`${ORDER_SCRIPT}?action=shipping&order_id=${orderId}&set=${encodeURIComponent(JSON.stringify(values))}`);
		const none = { shipping_method: String(shipping.shipping_method).trim().startsWith('{') ? '[]' : '', shipping_code: '' };

		await setShipping(none);
		await openAdminOrder(page, token, orderId);
		await expect(page.locator('#input-frenet-tracking-code')).toHaveValue(TRACKING_CODE);
		await expect(await saveTracking(page, '', '')).toHaveClass(/alert-success/);
		await page.goto(adminOrder(token, orderId));
		await expect(page.locator('#history')).toContainText('Frenet tracking code removed.');
		await expect(page.locator('#frenet-tracking')).toHaveCount(0);
		await setShipping(shipping);
		await openAdminOrder(page, token, orderId);
		await expect(await saveTracking(page, TRACKING_CODE, TRACKING_LINK)).toHaveClass(/alert-success/);
	});

	await test.step('Scenario 9: uploading the package again and opening the settings keeps the saved code', async () => {
		await upload(page, token, PACKAGE);
		await openSettings(page, token);
		await openAdminOrder(page, token, orderId);
		await expect(page.locator('#input-frenet-tracking-code')).toHaveValue(TRACKING_CODE);
		await expect(page.locator('#input-frenet-tracking-url')).toHaveValue(TRACKING_LINK);
		await expectTracking(page, orderId, TRACKING_CODE, TRACKING_LINK);
		expect((await orderData(page, 'admin', orderId)).tracking_events).toBe(8);
	});

	await test.step('Deleting the order removes its tracking', async () => {
		expect((await orderData(page, 'admin', orderId)).row).toBe(true);
		await page.goto(`admin/index.php?route=sale/order&filter_order_id=${orderId}&user_token=${token}`);
		await page.locator(`input[name="selected[]"][value="${orderId}"]`).check();
		page.once('dialog', (dialog) => dialog.accept());

		const deleted = page.waitForResponse(/route=sale(\/|%2F)order(\||%7C|\.)(call|delete)/);

		await page.locator('#button-delete, button[formaction*="sale/order.delete"]').click();
		expect((await (await deleted).json()).success).toBeTruthy();

		const data = await orderData(page, 'admin', orderId);

		expect(data.row).toBe(false);
		expect(data.order?.order_id).toBeUndefined();
	});

	await test.step('Order 1 keeps a code for the uninstall', async () => {
		await page.request.get(`${ORDER_SCRIPT}?action=affiliate&order_id=1&tracking=${AFFILIATE}`);
		await openAdminOrder(page, token, 1);
		await expect(await saveTracking(page, TRACKING_CODE, TRACKING_LINK)).toHaveClass(/alert-success/);
		await expectTracking(page, 1, TRACKING_CODE, TRACKING_LINK);
	});

	expect(errors).toEqual([]);
});

test('@tracking-upgrade saves the Frenet tracking code on the order screen of the upgraded store', async ({ page }, testInfo) => {
	const errors = watch(page);
	const token = await login(page);

	await page.request.get(`${ORDER_SCRIPT}?action=affiliate&order_id=1&tracking=${AFFILIATE}`);
	await openAdminOrder(page, token, 1);
	await expect(await saveTracking(page, TRACKING_CODE, TRACKING_LINK)).toHaveClass(/alert-success/);
	await expect(page.locator('#history')).toContainText(`Frenet tracking code: ${TRACKING_CODE}`);
	await page.screenshot({ path: testInfo.outputPath('tracking-upgrade.png'), fullPage: true });
	await expectTracking(page, 1, TRACKING_CODE, TRACKING_LINK);

	const data = await orderData(page, 'catalog', 1);

	expect(data.table).toBe(true);
	expect(data.tracking_events).toBe(8);
	expect(errors).toEqual([]);
});

test('@uninstall removes Frenet from Extensions > Extensions > Shipping', async ({ page }) => {
	const errors = watch(page);
	const token = await login(page);
	const row = await shippingRow(page, token);

	page.once('dialog', (dialog) => dialog.accept());
	await row.locator('a.btn-danger').click();
	await expect(page.locator('#extension tr', { hasText: 'Frenet' }).locator('a.btn-success')).toBeVisible();
	await openProduct(page, PRODUCT_ID);
	await expect(page.locator('#frenet-simulator')).toHaveCount(0);
	await page.goto(adminOrder(token, 1));
	await expect(page.locator('#content')).toBeVisible();
	await expect(page.locator('#frenet-tracking')).toHaveCount(0);

	const data = await orderData(page, 'admin', 1);

	expect(data.table).toBe(false);
	expect(data.tracking_events).toBe(0);
	expect(data.keys).toEqual([]);
	await loginCustomer(page);
	await openAccountOrder(page, 1);
	await expect(page.locator('#frenet-tracking')).toHaveCount(0);
	expect(errors).toEqual([]);
});
