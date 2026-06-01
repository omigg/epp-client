<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for all domain delete variants — covers all 4 official EURid examples:
 *   01 — scheduled delete (future delDate)
 *   02 — immediate delete (no extension)
 *   03 — scheduled delete with past date (server rejects gracefully)
 *   undelete01 — cancel scheduled delete (domain-ext:cancel)
 */
class DomainDeleteVariantsTest extends TestCase
{
    private string $examplesDir;

    protected function setUp(): void
    {
        $examplesDir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-delete');
        if ($examplesDir === false) {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }
        $this->examplesDir = $examplesDir;
    }

    public function testDelete01IsScheduledWithExtension(): void
    {
        $path = $this->examplesDir . '/domain-delete01-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $this->assertNotEmpty($xpath->evaluate('string(//domain:delete/domain:name)'));
        $delDate = $xpath->evaluate('string(//de:delete/de:schedule/de:delDate)');
        $this->assertNotEmpty($delDate, 'Scheduled delete must have domain-ext:delDate');
        $this->assertStringStartsWith('2024-', $delDate);
    }

    public function testDelete02IsImmediateWithoutExtension(): void
    {
        $path = $this->examplesDir . '/domain-delete02-cmd.xml';
        $xml = file_get_contents($path);
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');

        $this->assertNotEmpty($xpath->evaluate('string(//domain:delete/domain:name)'));
        // Immediate delete has NO domain-ext extension
        $this->assertStringNotContainsString('domain-ext-2.6', $xml,
            'Immediate delete must not have EURid extension');
    }

    public function testDelete03HasPastDateInExtension(): void
    {
        $path = $this->examplesDir . '/domain-delete03-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $delDate = $xpath->evaluate('string(//de:delete/de:schedule/de:delDate)');
        $this->assertNotEmpty($delDate, 'Past-date delete must still have domain-ext:delDate');
        $this->assertStringStartsWith('2010-', $delDate, 'delete03 uses past date 2010');
    }

    public function testUndelete01HasCancelExtension(): void
    {
        $path = $this->examplesDir . '/domain-undelete01-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $xpath->registerNamespace('de', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $this->assertNotEmpty($xpath->evaluate('string(//domain:delete/domain:name)'));
        // Undelete uses domain-ext:cancel (empty element)
        $cancel = $xpath->query('//de:delete/de:cancel');
        $this->assertSame(1, $cancel->length, 'Undelete must have <domain-ext:cancel/>');
    }

    // -------------------------------------------------------------------------
    // Response parsing
    // -------------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function deleteResponseProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-delete');
        return [
            'delete01-resp'   => [$dir . '/domain-delete01-resp.xml'],
            'delete02-resp'   => [$dir . '/domain-delete02-resp.xml'],
            'delete03-resp'   => [$dir . '/domain-delete03-resp.xml'],
            'undelete01-resp' => [$dir . '/domain-undelete01-resp.xml'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('deleteResponseProvider')]
    public function testDeleteResponseHasResultCode(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertContains($code, [1000, 1001, 2003, 2304, 2308],
            "Delete response must have a valid EPP result code: $path");
    }

    // -------------------------------------------------------------------------
    // Implementation tests
    // -------------------------------------------------------------------------

    public function testEuEppHasDomainDeleteScheduled(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString('function domainDeleteScheduled(', $source);
    }

    public function testEuEppHasDomainUndelete(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString(
            'function domainUndelete(',
            $source,
            'EuEpp must have domainUndelete() for cancel-scheduled-delete'
        );
    }

    public function testDomainUndeleteUsesCancelExtension(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $pos = strpos($source, 'function domainUndelete(');
        $this->assertNotFalse($pos);
        $methodSrc = substr($source, $pos, 2000);
        $this->assertStringContainsString('domain-ext:cancel', $methodSrc);
        $this->assertStringContainsString('domain-ext-2.6', $methodSrc);
    }

    public function testBaseEppHasDomainDeleteMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Epp.php');
        $this->assertStringContainsString(
            'function domainDelete(',
            $source,
            'Base Epp must have domainDelete() for immediate delete'
        );
    }
}
