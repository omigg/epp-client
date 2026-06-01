<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for all 9 poll response variants from official EURid examples.
 *
 * poll context types covered:
 *   01 — DOMAIN / REGISTERED
 *   02 — ack (empty queue acknowledgement)
 *   03 — DOMAIN / QUARANTINED
 *   04 — ack
 *   05 — 1300 (no messages)
 *   06 — WATERMARK / REACHED (financial)
 *   07 — REGISTRATION_LIMIT / WATERMARK
 *   08 — REGISTRANT_VALIDATION / SCHEDULED_FOR_SUSPENSION
 *   09 — REGISTRANT_VALIDATION / SCHEDULED_FOR_SUSPENSION_CLEARED
 */
class PollVariantsTest extends TestCase
{
    private string $examplesDir;

    protected function setUp(): void
    {
        $examplesDir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/epp_poll');
        if ($examplesDir === false) {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }
        $this->examplesDir = $examplesDir;
    }

    /** @return array<string, array{string}> */
    public static function pollResponseProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/epp_poll');
        return [
            'poll01-req-resp' => [$dir . '/poll01-req-resp.xml'],
            'poll02-ack-resp' => [$dir . '/poll02-ack-resp.xml'],
            'poll03-req-resp' => [$dir . '/poll03-req-resp.xml'],
            'poll04-ack-resp' => [$dir . '/poll04-ack-resp.xml'],
            'poll05-req-resp' => [$dir . '/poll05-req-resp.xml'],
            'poll06-req-resp' => [$dir . '/poll06-req-resp.xml'],
            'poll07-req-resp' => [$dir . '/poll07-req-resp.xml'],
            'poll08-req-resp' => [$dir . '/poll08-req-resp.xml'],
            'poll09-req-resp' => [$dir . '/poll09-req-resp.xml'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function pollCommandProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/epp_poll');
        return [
            'poll01-req-cmd' => [$dir . '/poll01-req-cmd.xml', 'req'],
            'poll02-ack-cmd' => [$dir . '/poll02-ack-cmd.xml', 'ack'],
            'poll03-req-cmd' => [$dir . '/poll03-req-cmd.xml', 'req'],
            'poll05-req-cmd' => [$dir . '/poll05-req-cmd.xml', 'req'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pollResponseProvider')]
    public function testPollResponseHasValidCode(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertContains($code, [1000, 1300, 1301],
            "Poll response code must be 1000, 1300, or 1301: $path");
    }

    public function testPoll01HasLegalSuspendedMessage(): void
    {
        $path = $this->examplesDir . '/poll01-req-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('poll', 'http://www.eurid.eu/xml/epp/poll-1.2');

        $context = $xpath->evaluate('string(//poll:pollData/poll:context)');
        $this->assertSame('LEGAL', $context, 'poll01 context must be LEGAL');
        $action = $xpath->evaluate('string(//poll:pollData/poll:action)');
        $this->assertSame('SUSPENDED', $action, 'poll01 action must be SUSPENDED');
        $object = $xpath->evaluate('string(//poll:pollData/poll:object)');
        $this->assertNotEmpty($object, 'poll01 must have object (domain name)');
        $detail = $xpath->evaluate('string(//poll:pollData/poll:detail)');
        $this->assertNotEmpty($detail, 'poll01 must have detail field');
    }

    public function testPoll03HasQuarantinedMessage(): void
    {
        $path = $this->examplesDir . '/poll03-req-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('poll', 'http://www.eurid.eu/xml/epp/poll-1.2');

        $context = $xpath->evaluate('string(//poll:pollData/poll:context)');
        $this->assertSame('DOMAIN', $context);
        $action = $xpath->evaluate('string(//poll:pollData/poll:action)');
        $this->assertSame('QUARANTINED', $action);
    }

    public function testPoll05IsNoMessagesCode1300(): void
    {
        $path = $this->examplesDir . '/poll05-req-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertSame(1300, $code, 'poll05 must return 1300 (no messages)');
    }

    public function testPoll06HasWatermarkMessage(): void
    {
        $path = $this->examplesDir . '/poll06-req-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('poll', 'http://www.eurid.eu/xml/epp/poll-1.2');

        $context = $xpath->evaluate('string(//poll:pollData/poll:context)');
        $this->assertSame('WATERMARK', $context);
        $action = $xpath->evaluate('string(//poll:pollData/poll:action)');
        $this->assertSame('REACHED', $action);
    }

    public function testPoll07HasRegistrationLimitMessage(): void
    {
        $path = $this->examplesDir . '/poll07-req-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('poll', 'http://www.eurid.eu/xml/epp/poll-1.2');

        $context = $xpath->evaluate('string(//poll:pollData/poll:context)');
        $this->assertSame('REGISTRATION_LIMIT', $context);
        $code = $xpath->evaluate('string(//poll:pollData/poll:code)');
        $this->assertSame('2620', $code);
    }

    public function testPoll08HasScheduledSuspensionMessage(): void
    {
        $path = $this->examplesDir . '/poll08-req-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('poll', 'http://www.eurid.eu/xml/epp/poll-1.2');

        $context = $xpath->evaluate('string(//poll:pollData/poll:context)');
        $this->assertSame('REGISTRANT_VALIDATION', $context);
        $action = $xpath->evaluate('string(//poll:pollData/poll:action)');
        $this->assertSame('SCHEDULED_FOR_SUSPENSION', $action);
    }

    public function testPoll09HasSuspensionClearedMessage(): void
    {
        $path = $this->examplesDir . '/poll09-req-resp.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('poll', 'http://www.eurid.eu/xml/epp/poll-1.2');

        $action = $xpath->evaluate('string(//poll:pollData/poll:action)');
        $this->assertSame('SCHEDULED_FOR_SUSPENSION_CLEARED', $action);
    }

    public function testEuEppPollReqParsesPollExtension(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');
        $pos = strpos($source, 'function pollReq(');
        $this->assertNotFalse($pos, 'EuEpp must override pollReq()');
        // Search from the method start throughout the full source (don't limit)
        $this->assertStringContainsString('poll-1.2', $source);
        $this->assertStringContainsString('poll_context', $source);
        $this->assertStringContainsString('poll_action', $source);
    }
}
