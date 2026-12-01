<?php
declare(strict_types=1);

namespace Frenet\Tests\Quote;

use Frenet\Quote\Service;
use PHPUnit\Framework\TestCase;

final class ServiceTest extends TestCase {
	public function testFillsTheTemplateWithTheServiceAndTheDays(): void {
		self::assertSame('SEDEX - em até 3 dia(s)', (new Service('03220', 'SEDEX', 42.5, 3))->getTitle('%s - em até %d dia(s)', 0));
	}

	public function testShowsOnlyTheServiceWithoutATemplateOrADeliveryTime(): void {
		self::assertSame('SEDEX', (new Service('03220', 'SEDEX', 42.5, 3))->getTitle('', 2));
		self::assertSame('Jadlog', (new Service('JADLOG', 'Jadlog', 50.0, 0))->getTitle('%s - em até %d dia(s)', 0));
	}

	public function testAddsTheAdditionalDaysToTheDeliveryTime(): void {
		self::assertSame('SEDEX - em até 5 dia(s)', (new Service('03220', 'SEDEX', 42.5, 3))->getTitle('%s - em até %d dia(s)', 2));
		self::assertSame('Jadlog - em até 2 dia(s)', (new Service('JADLOG', 'Jadlog', 50.0, 0))->getTitle('%s - em até %d dia(s)', 2));
		self::assertSame('SEDEX - em até 3 dia(s)', (new Service('03220', 'SEDEX', 42.5, 3))->getTitle('%s - em até %d dia(s)', -4));
	}

	public function testEscapesTheServiceName(): void {
		self::assertSame('&lt;b&gt;SEDEX&lt;/b&gt; - 3', (new Service('03220', '<b>SEDEX</b>', 42.5, 3))->getTitle('%s - %d', 0));
	}

	public function testAddsTheMessageOfTheFrenetApiInParentheses(): void {
		$service = new Service('03298', 'PAC', 25.9, 7, 'Correios', 'Área de risco');

		self::assertSame('PAC - Em média 7 dia(s) (Área de risco)', $service->getTitle('%s - Em média %d dia(s)', 0));
		self::assertSame('PAC (Área de risco)', $service->getTitle('', 0));
		self::assertSame('Área de risco', $service->getMessage());
		self::assertSame('Correios', $service->getCarrier());
	}

	public function testEscapesTheNameAndTheMessageOfTheFrenetApiForTheHtmlOfTheTitle(): void {
		$service = new Service('JET', 'J&T Standard', 25.9, 2, 'J&T', 'Prazo <b>estendido</b> "x"');

		self::assertSame('J&amp;T Standard - 2 dias (Prazo &lt;b&gt;estendido&lt;/b&gt; &quot;x&quot;)', $service->getTitle('%s - %d dias', 0));
	}
}
