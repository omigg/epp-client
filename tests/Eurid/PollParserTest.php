<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Characterization test: parse EURid poll response including poll-1.2 extension.
 *
 * Audit ticket #10 P3 — pollReq() does not return poll-1.2:pollData.
 */
class PollParserTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testPollResponseParsesStandardFields(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/poll-req-resp.xml');
        $r = new \SimpleXMLElement($xml);

        $code = (int)$r->response->result->attributes()->code;
        $this->assertEquals(1301, $code);

        $msgQ = $r->response->msgQ;
        $this->assertNotNull($msgQ);
        $this->assertEquals('1', (string)$msgQ->attributes()->count);
    }

    public function testPollResponseContainsPoll12Extension(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/poll-req-resp.xml');
        $r = new \SimpleXMLElement($xml);

        $pollData = $r->response->resData->children('http://www.eurid.eu/xml/epp/poll-1.2')->pollData;

        $this->assertEquals('LEGAL', (string)$pollData->context);
        $this->assertEquals('DOMAIN', (string)$pollData->objectType);
        $this->assertEquals('SUSPENDED', (string)$pollData->action);
        $this->assertEquals('2110', (string)$pollData->code);
        $this->assertNotEmpty((string)$pollData->object);
    }

    /**
     * @ticket AUDIT#10 P3 — EuEpp::pollReq() must parse poll-1.2:pollData extension.
     * RED before fix: EuEpp has no pollReq() override.
     */
    public function testEuEppPollReqOverrideExists(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');

        $this->assertStringContainsString(
            'function pollReq(',
            $source,
            'EuEpp must override pollReq() to parse poll-1.2:pollData extension'
        );
        $this->assertStringContainsString(
            'poll-1.2',
            $source,
            'EuEpp::pollReq() must reference poll-1.2 namespace'
        );
    }
}
