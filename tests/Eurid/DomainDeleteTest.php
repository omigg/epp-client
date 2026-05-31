<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for domainDelete scheduled delete — AUDIT P3:
 * Base delete works; missing domain-ext-2.6:delete with <domain-ext:schedule> for future delete date.
 */
class DomainDeleteTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testOfficialExampleHasScheduleExtension(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-delete-scheduled-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain-ext', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');
        $delDate = $xpath->evaluate('string(//domain-ext:delDate)');
        $this->assertNotEmpty($delDate, 'domain-ext:delDate must be present in scheduled delete');
    }

    public function testOfficialExampleNamespace(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-delete-scheduled-cmd.xml');
        $this->assertStringContainsString('http://www.eurid.eu/xml/epp/domain-ext-2.6', $xml);
    }

    /** @ticket AUDIT P3 — EuEpp must have domainDeleteScheduled() method */
    public function testEuEppHasDomainDeleteScheduledMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString(
            'function domainDeleteScheduled(',
            $source,
            'EuEpp must implement domainDeleteScheduled()'
        );
    }

    /** @ticket AUDIT P3 — domainDeleteScheduled must include domain-ext:schedule in XML template */
    public function testDomainDeleteScheduledTemplateHasScheduleBlock(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        preg_match('/public function domainDeleteScheduled\([^)]*\).*?(?=\n    (?:public|protected|private) function |\z)/s', $source, $matches);
        $this->assertNotEmpty($matches, 'domainDeleteScheduled method must exist');
        $this->assertStringContainsString('domain-ext:schedule', $matches[0]);
        $this->assertStringContainsString('domain-ext:delDate', $matches[0]);
    }
}
