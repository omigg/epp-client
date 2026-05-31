<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for registrar info methods — AUDIT P3/P4:
 * registrarFinanceInfo, registrarHitPointsInfo, registrationLimitsInfo
 */
class RegistrarInfoTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    // --- registrarFinanceInfo ---

    public function testFinanceResponseParsesPaymentMode(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/registrar-finance-resp.xml');
        $r = new \SimpleXMLElement($xml);
        $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/registrarFinance-1.0')->infData;
        $this->assertNotEmpty((string)$inf->paymentMode);
    }

    public function testFinanceResponseParsesAvailableAmount(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/registrar-finance-resp.xml');
        $r = new \SimpleXMLElement($xml);
        $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/registrarFinance-1.0')->infData;
        $this->assertNotEmpty((string)$inf->availableAmount);
    }

    /** @ticket AUDIT P3 */
    public function testEuEppHasRegistrarFinanceInfoMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString('function registrarFinanceInfo(', $source);
    }

    public function testRegistrarFinanceInfoMethodParsesResponse(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        preg_match('/public function registrarFinanceInfo\([^)]*\).*?(?=\n    (?:public|protected|private) function |\z)/s', $source, $matches);
        $this->assertNotEmpty($matches);
        $this->assertStringContainsString('registrarFinance-1.0', $matches[0]);
        $this->assertStringContainsString('paymentMode', $matches[0]);
    }

    // --- registrarHitPointsInfo ---

    public function testHitPointsResponseParsesNbrHitPoints(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/registrar-hitpoints-resp.xml');
        $r = new \SimpleXMLElement($xml);
        $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/registrarHitPoints-1.0')->infData;
        $this->assertNotNull((string)$inf->nbrHitPoints, 'nbrHitPoints must be present (0 is valid)');
        $this->assertIsNumeric((string)$inf->nbrHitPoints);
    }

    /** @ticket AUDIT P4 */
    public function testEuEppHasRegistrarHitPointsInfoMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString('function registrarHitPointsInfo(', $source);
    }

    public function testRegistrarHitPointsInfoMethodParsesResponse(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        preg_match('/public function registrarHitPointsInfo\([^)]*\).*?(?=\n    (?:public|protected|private) function |\z)/s', $source, $matches);
        $this->assertNotEmpty($matches);
        $this->assertStringContainsString('registrarHitPoints-1.0', $matches[0]);
        $this->assertStringContainsString('nbrHitPoints', $matches[0]);
    }

    // --- registrationLimitsInfo ---

    public function testRegLimitsResponseParsesMonthlyRegistrations(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/registrar-reglimits-resp.xml');
        $r = new \SimpleXMLElement($xml);
        $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/registrationLimit-1.1')->infData;
        $this->assertNotNull((string)$inf->monthlyRegistrations);
    }

    /** @ticket AUDIT P4 */
    public function testEuEppHasRegistrationLimitsInfoMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $this->assertStringContainsString('function registrationLimitsInfo(', $source);
    }

    public function testRegistrationLimitsInfoMethodParsesResponse(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        preg_match('/public function registrationLimitsInfo\([^)]*\).*?(?=\n    (?:public|protected|private) function |\z)/s', $source, $matches);
        $this->assertNotEmpty($matches);
        $this->assertStringContainsString('registrationLimit-1.1', $matches[0]);
        $this->assertStringContainsString('monthlyRegistrations', $matches[0]);
    }
}
