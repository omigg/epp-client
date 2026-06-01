<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Tests for domain-ext-2.6:update extension in domainUpdateNS() and domainUpdateContact().
 *
 * AUDIT P3:
 * - domainUpdateNS: missing nsgroup add/rem via domain-ext:update
 * - domainUpdateContact: missing onsite/reseller contacts via domain-ext:update
 */
class DomainUpdateExtTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    // --- Fixtures verify official examples ---

    public function testNsgroupUpdateFixtureHasDomainExtUpdate(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-update-nsgroup-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain-ext', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');
        $nsgroup = $xpath->evaluate('string(//domain-ext:add/domain-ext:nsgroup)');
        $this->assertNotEmpty($nsgroup, 'domain-ext:nsgroup must be present in add block');
    }

    public function testOnsiteUpdateFixtureHasDomainExtUpdate(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-update-onsite-cmd.xml');
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain-ext', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');
        $onsiteAdd = $xpath->evaluate('string(//domain-ext:add/domain-ext:contact[@type="onsite"])');
        $onsiteRem = $xpath->evaluate('string(//domain-ext:rem/domain-ext:contact[@type="onsite"])');
        $this->assertNotEmpty($onsiteAdd, 'domain-ext:add onsite contact required');
        $this->assertNotEmpty($onsiteRem, 'domain-ext:rem onsite contact required');
    }

    public function testDomainUpdateNsSendsNsgroupExtensionWithoutNameserverDiff(): void
    {
        $client = new EuEppTestDouble();

        $result = $client->domainUpdateNS(array(
            'domainname' => 'somedomain.eu',
            'nsgroups_add' => array('nsgroup-add'),
            'nsgroups_rem' => array('nsgroup-rem'),
            'keygroups_add' => array('keygroup-add'),
        ));

        $this->assertSame(1000, $result['code']);
        $this->assertCount(1, $client->requests, 'Extension-only update must not fetch current nameservers');

        $dom = new \DOMDocument();
        $dom->loadXML($client->requests[0]);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');
        $xpath->registerNamespace('domain-ext', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $this->assertSame('nsgroup-add', $xpath->evaluate('string(//domain-ext:update/domain-ext:add/domain-ext:nsgroup)'));
        $this->assertSame('nsgroup-rem', $xpath->evaluate('string(//domain-ext:update/domain-ext:rem/domain-ext:nsgroup)'));
        $this->assertSame('keygroup-add', $xpath->evaluate('string(//domain-ext:update/domain-ext:add/domain-ext:keygroup)'));
        $this->assertSame(0, $xpath->query('//domain:add/domain:ns|//domain:rem/domain:ns')->length);
    }

    public function testDomainUpdateContactSendsOnsiteExtension(): void
    {
        $client = new EuEppTestDouble();

        $result = $client->domainUpdateContact(array(
            'domainname' => 'somedomain.eu',
            'contacttype' => 'onsite',
            'new_contactid' => 'c-new',
            'old_contactid' => 'c-old',
        ));

        $this->assertSame(1000, $result['code']);

        $dom = new \DOMDocument();
        $dom->loadXML($client->requests[0]);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain-ext', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');

        $this->assertSame('c-new', $xpath->evaluate('string(//domain-ext:update/domain-ext:add/domain-ext:contact[@type="onsite"])'));
        $this->assertSame('c-old', $xpath->evaluate('string(//domain-ext:update/domain-ext:rem/domain-ext:contact[@type="onsite"])'));
    }
}
