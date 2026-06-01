<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Characterization test: parse domain-info response including domain-ext-2.6 extension.
 *
 * Audit ticket #7 P2 — domainInfo() does not return domain-ext fields.
 */
class DomainInfoParserTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testDomainInfoResponseParsesStandardFields(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-info-resp.xml');
        $r = new \SimpleXMLElement($xml);

        $infData = $r->response->resData->children('urn:ietf:params:xml:ns:domain-1.0')->infData;

        $this->assertEquals('somedomain.eu', (string)$infData->name);
        $this->assertEquals('somedomain_eu-EURID', (string)$infData->roid);
        $this->assertEquals('ok', (string)$infData->status->attributes()->s);
        $this->assertEquals('c2293', (string)$infData->registrant);
        $this->assertEquals('t000001', (string)$infData->clID);
    }

    public function testDomainInfoResponseParsesNameservers(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-info-resp.xml');
        $r = new \SimpleXMLElement($xml);

        $infData = $r->response->resData->children('urn:ietf:params:xml:ns:domain-1.0')->infData;

        $ns = [];
        foreach ($infData->ns->hostAttr as $hostAttr) {
            $ns[] = (string)$hostAttr->hostName;
        }
        $this->assertContains('a.somedomain.eu', $ns);
        $this->assertContains('b.somedomain.eu', $ns);
    }

    public function testEuEppDomainInfoParsesExtensionAndEscapesAuthInfo(): void
    {
        $secret = 'abc]]>$1<&';
        $client = new EuEppTestDouble(array(file_get_contents($this->fixtureDir . '/domain-info-resp.xml')));

        $result = $client->domainInfo(array(
            'domainname' => 'somedomain.eu',
            'authInfoPw' => $secret,
        ));

        $this->assertSame(1000, $result['code']);
        $this->assertSame('false', $result['onHold']);
        $this->assertSame('BE', $result['registrantCountry']);
        $this->assertContains('nsgroup-102021120830', $result['nsgroups']);

        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($client->requests[0]));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('domain', 'urn:ietf:params:xml:ns:domain-1.0');

        $this->assertSame($secret, $xpath->evaluate('string(//domain:authInfo/domain:pw)'));
    }

    /**
     * @ticket AUDIT#7 P2 — domainInfo() does not parse domain-ext-2.6 extension.
     * EuEpp override must return these fields in the return array.
     */
    public function testDomainInfoResponseContainsDomainExt26(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/domain-info-resp.xml');
        $r = new \SimpleXMLElement($xml);

        $ext = $r->response->extension->children('http://www.eurid.eu/xml/epp/domain-ext-2.6')->infData;

        $this->assertEquals('false', (string)$ext->onHold);
        $this->assertEquals('false', (string)$ext->reserved);
        $this->assertEquals('false', (string)$ext->quarantined);
        $this->assertEquals('false', (string)$ext->suspended);
        $this->assertEquals('false', (string)$ext->seized);
        $this->assertEquals('false', (string)$ext->delayed);
        $this->assertEquals('7', (string)$ext->maxExtensionPeriod);
        $this->assertEquals('BE', (string)$ext->registrantCountry);

        // onsite contacts
        $onsiteContacts = [];
        foreach ($ext->contact as $c) {
            if ((string)$c->attributes()->type === 'onsite') {
                $onsiteContacts[] = (string)$c;
            }
        }
        $this->assertContains('c2295', $onsiteContacts);

        // nsgroups
        $nsgroups = [];
        foreach ($ext->nsgroup as $ng) {
            $nsgroups[] = (string)$ng;
        }
        $this->assertCount(2, $nsgroups);
        $this->assertContains('nsgroup-102021120830', $nsgroups);
    }
}
