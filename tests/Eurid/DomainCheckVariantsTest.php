<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for all 5 domain-check variants from official EURid examples.
 *
 *   01 — single domain available
 *   02 — multiple domains check
 *   03 — IDN domain
 *   04 — unavailable domain
 *   05 — multiple mixed results
 */
class DomainCheckVariantsTest extends TestCase
{
    private string $examplesDir;

    protected function setUp(): void
    {
        $examplesDir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-check');
        if ($examplesDir === false) {
            self::markTestSkipped('docs-eurid/EPP_examples is not available.');
        }
        $this->examplesDir = $examplesDir;
    }

    /** @return array<string, array{string}> */
    public static function checkResponseProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-check');
        return [
            'check01-resp' => [$dir . '/domain-check01-resp.xml'],
            'check02-resp' => [$dir . '/domain-check02-resp.xml'],
            'check03-resp' => [$dir . '/domain-check03-resp.xml'],
            'check04-resp' => [$dir . '/domain-check04-resp.xml'],
            'check05-resp' => [$dir . '/domain-check05-resp.xml'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function checkCommandProvider(): array
    {
        $dir = realpath(__DIR__ . '/../../..' . '/docs-eurid/EPP_examples/domains/domain-check');
        return [
            'check01-cmd' => [$dir . '/domain-check01-cmd.xml'],
            'check02-cmd' => [$dir . '/domain-check02-cmd.xml'],
            'check03-cmd' => [$dir . '/domain-check03-cmd.xml'],
            'check04-cmd' => [$dir . '/domain-check04-cmd.xml'],
            'check05-cmd' => [$dir . '/domain-check05-cmd.xml'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('checkCommandProvider')]
    public function testCheckCommandHasDomainNames(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $names = $xpath->query('//domain:check/domain:name');
        $this->assertGreaterThan(0, $names->length, "Must have domain:name elements: $path");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('checkResponseProvider')]
    public function testCheckResponseHasCode1000(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('epp', 'urn:ietf:params:xml:ns:epp-1.0');
        $code = (int)$xpath->evaluate('string(//epp:result/@code)');
        $this->assertSame(1000, $code, "Check response must return code 1000: $path");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('checkResponseProvider')]
    public function testCheckResponseHasAvailability(string $path): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $cdData = $xpath->query('//domain:chkData/domain:cd');
        $this->assertGreaterThan(0, $cdData->length, "Must have domain:cd elements: $path");
        $avail = $xpath->evaluate('string(//domain:chkData/domain:cd[1]/domain:name/@avail)');
        // EURid uses boolean string "true"/"false" OR integer "0"/"1"
        $this->assertContains($avail, ['0', '1', 'true', 'false'],
            "domain:name @avail must be 0/1/true/false: $path");
    }

    public function testCheck01HasMultipleDomains(): void
    {
        // check01 has multiple domain names in one check command
        $path = $this->examplesDir . '/domain-check01-cmd.xml';
        $dom = new \DOMDocument();
        $dom->loadXML(file_get_contents($path));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $names = $xpath->query('//domain:check/domain:name');
        $this->assertGreaterThan(1, $names->length, 'check01 must have multiple domain names');
    }

    public function testEuEppHasDomainCheckMethod(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Epp.php');
        $this->assertStringContainsString(
            'function domainCheck(',
            $source,
            'Epp must have domainCheck() method'
        );
    }
}
