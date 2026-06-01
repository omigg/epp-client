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

    public function testEuEppPollReqParsesPollDataExtension(): void
    {
        $client = new EuEppTestDouble(array(file_get_contents($this->fixtureDir . '/poll-req-resp.xml')));

        $result = $client->pollReq();

        $this->assertSame(1301, $result['code']);
        $this->assertSame('LEGAL', $result['poll_context']);
        $this->assertSame('DOMAIN', $result['poll_objectType']);
        $this->assertSame('SUSPENDED', $result['poll_action']);
        $this->assertStringContainsString('<poll op="req"/>', $client->requests[0]);
    }
}
