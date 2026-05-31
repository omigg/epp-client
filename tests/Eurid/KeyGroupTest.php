<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for keygroup XML structure (operations completely missing from EuEpp).
 *
 * Audit ticket #9 P3 — keyGroup* operations missing.
 */
class KeyGroupTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testKeyGroupCreateCommandStructure(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/keygroup-create-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('keygroup', 'http://www.eurid.eu/xml/epp/keygroup-1.1');

        $name = $xpath->evaluate('string(//keygroup:create/keygroup:name)');
        $this->assertNotEmpty($name, 'keygroup:name must be present in create command');
    }

    public function testKeyGroupNamespace(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/keygroup-create-cmd.xml');
        $this->assertStringContainsString(
            'http://www.eurid.eu/xml/epp/keygroup-1.1',
            $xml,
            'keygroup namespace must be keygroup-1.1'
        );
    }

    public function testKeyGroupInfoResponseParsesKeyData(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/keygroup-info-resp.xml');
        $r = new \SimpleXMLElement($xml);
        $infData = $r->response->resData->children('http://www.eurid.eu/xml/epp/keygroup-1.1')->infData;
        $name = (string)$infData->name;
        $this->assertNotEmpty($name);
        $keyDataList = [];
        foreach ($infData->keyData as $kd) {
            $keyDataList[] = [
                'flags' => (string)$kd->flags,
                'protocol' => (string)$kd->protocol,
                'alg' => (string)$kd->alg,
                'pubKey' => trim((string)$kd->pubKey),
            ];
        }
        $this->assertCount(4, $keyDataList, 'fixture has 4 keyData entries');
        $this->assertEquals('256', $keyDataList[0]['flags']);
    }

    /**
     * @ticket AUDIT#9 P3 — EuEpp must implement keyGroup* operations.
     * RED before fix: EuEpp.php has no keyGroup methods.
     */
    public function testEuEppHasKeyGroupMethods(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');

        foreach (['keyGroupCheck', 'keyGroupCreate', 'keyGroupInfo', 'keyGroupUpdate', 'keyGroupDelete'] as $method) {
            $this->assertStringContainsString(
                "function {$method}(",
                $source,
                "EuEpp must implement {$method}()"
            );
        }
    }
}
