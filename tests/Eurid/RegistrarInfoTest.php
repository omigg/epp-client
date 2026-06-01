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

    public function testRegistrarFinanceInfoMethodParsesResponse(): void
    {
        $client = new EuEppTestDouble(array(file_get_contents($this->fixtureDir . '/registrar-finance-resp.xml')));

        $result = $client->registrarFinanceInfo();

        $this->assertSame(1000, $result['code']);
        $this->assertSame('PRE_PAYMENT', $result['paymentMode']);
        $this->assertNotEmpty($result['availableAmount']);
        $this->assertStringContainsString('registrarFinance-1.0', $client->requests[0]);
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

    public function testRegistrarHitPointsInfoMethodParsesResponse(): void
    {
        $client = new EuEppTestDouble(array(file_get_contents($this->fixtureDir . '/registrar-hitpoints-resp.xml')));

        $result = $client->registrarHitPointsInfo();

        $this->assertSame(1000, $result['code']);
        $this->assertIsNumeric($result['nbrHitPoints']);
        $this->assertStringContainsString('registrarHitPoints-1.0', $client->requests[0]);
    }

    // --- registrationLimitsInfo ---

    public function testRegLimitsResponseParsesMonthlyRegistrations(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/registrar-reglimits-resp.xml');
        $r = new \SimpleXMLElement($xml);
        $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/registrationLimit-1.1')->infData;
        $this->assertNotNull((string)$inf->monthlyRegistrations);
    }

    public function testRegistrationLimitsInfoMethodParsesResponse(): void
    {
        $client = new EuEppTestDouble(array(file_get_contents($this->fixtureDir . '/registrar-reglimits-resp.xml')));

        $result = $client->registrationLimitsInfo();

        $this->assertSame(1000, $result['code']);
        $this->assertNotSame('', $result['monthlyRegistrations']);
        $this->assertStringContainsString('registrationLimit-1.1', $client->requests[0]);
    }
}
