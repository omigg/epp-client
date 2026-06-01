<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for domain renew — covers all 5 official EURid examples.
 *
 * Renew uses standard EPP (domain-1.0) — no EURid-specific extension.
 * The base Epp::domainRenew() handles it; EuEpp does not need to override.
 */
class DomainRenewTest extends TestCase
{
    private string $examplesDir;

    protected function setUp(): void
    {
        $this->examplesDir = __DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-renew';
        $this->examplesDir = realpath($this->examplesDir) ?: $this->examplesDir;
        if (!is_dir($this->examplesDir)) {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }
    }

    /** @return array<string, array{string, int, string}> */
    public static function renewExampleProvider(): array
    {
        return [
            'renew01 — 5y'  => ['domain-renew01-cmd.xml', 5,  'y'],
            'renew02 — 8y'  => ['domain-renew02-cmd.xml', 8,  'y'],
            'renew03 — 8y'  => ['domain-renew03-cmd.xml', 8,  'y'],
            'renew04 — 24m' => ['domain-renew04-cmd.xml', 24, 'm'],
            'renew05 — 4y'  => ['domain-renew05-cmd.xml', 4,  'y'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('renewExampleProvider')]
    public function testRenewExampleHasRequiredStructure(string $filename, int $expectedPeriod, string $unit): void
    {
        $path = $this->examplesDir . '/' . $filename;
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');

        $this->assertNotEmpty(
            $xpath->evaluate('string(//domain:renew/domain:name)'),
            "domain:name must be present in $filename"
        );
        $this->assertNotEmpty(
            $xpath->evaluate('string(//domain:renew/domain:curExpDate)'),
            "domain:curExpDate must be present in $filename"
        );
        $period = (int)$xpath->evaluate('string(//domain:renew/domain:period)');
        $this->assertSame($expectedPeriod, $period, "period must be $expectedPeriod in $filename");
        $this->assertSame(
            $unit,
            $xpath->evaluate('string(//domain:renew/domain:period/@unit)'),
            "period unit must be '$unit' in $filename"
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('renewExampleProvider')]
    public function testRenewExampleHasNoEuridExtension(string $filename, int $expectedPeriod, string $unit): void
    {
        $path = $this->examplesDir . '/' . $filename;
        $xml = file_get_contents($path);
        // EURid renew uses plain domain-1.0 — no domain-ext-2.6 needed
        $this->assertStringNotContainsString(
            'domain-ext-2.6',
            $xml,
            "Renew command must not require EURid extension: $filename"
        );
    }

    public function testRenewResponseParsesExDate(): void
    {
        $path = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-renew/domain-renew01-resp.xml');
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');

        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertSame(1000, $code, 'Renew response must return code 1000');
        $name = $xpath->evaluate('string(//domain:renData/domain:name)');
        $this->assertNotEmpty($name, 'domain:name must be present in renew response');
        $exDate = $xpath->evaluate('string(//domain:renData/domain:exDate)');
        $this->assertNotEmpty($exDate, 'domain:exDate must be present in renew response');
    }

    public function testBaseEppHasDomainRenewMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Epp.php');
        $this->assertStringContainsString(
            'function domainRenew(',
            $source,
            'Epp base class must have domainRenew() method'
        );
        $this->assertStringContainsString(
            'domain:renew',
            $source,
            'domainRenew() must use domain:renew element'
        );
        $this->assertStringContainsString(
            'domain:curExpDate',
            $source,
            'domainRenew() must use domain:curExpDate element'
        );
    }
}
