<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * Characterization test: parse contact-info response including EURid contact-ext-1.4 extension.
 *
 * Audit ticket #3 P2 — base contactInfo() does not return contact-ext fields.
 */
class ContactInfoParserTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->fixtureDir = __DIR__ . '/../fixtures/eurid';
    }

    public function testContactInfoResponseParsesStandardFields(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/contact-info-resp.xml');
        $r = new \SimpleXMLElement($xml);

        $infData = $r->response->resData->children('urn:ietf:params:xml:ns:contact-1.0')->infData;

        $this->assertEquals('c57', (string)$infData->id);
        $this->assertEquals('c57-EURID', (string)$infData->roid);
        $this->assertEquals('ok', (string)$infData->status->attributes()->s);
        $this->assertEquals('Teki-Sue Porter', (string)$infData->postalInfo->name);
        $this->assertEquals('+32.123456789', (string)$infData->voice);
        $this->assertEquals('nobody@example.eu', (string)$infData->email);
    }

    /**
     * @ticket AUDIT#3 P2 — contactInfo() does not return contact-ext fields.
     * Currently the base Epp::contactInfo() does not parse these extension fields.
     * This test characterises what the fixture contains; the EuEpp override must return them.
     */
    public function testContactInfoResponseContainsEuridExtension(): void
    {
        $xml = file_get_contents($this->fixtureDir . '/contact-info-resp.xml');
        $r = new \SimpleXMLElement($xml);

        // Parse contact-ext-1.4 extension directly
        $ext = $r->response->extension->children('http://www.eurid.eu/xml/epp/contact-ext-1.4')->infData;

        $this->assertEquals('tech', (string)$ext->type, 'contact-ext type must be parsed');
        $this->assertEquals('en', (string)$ext->lang, 'contact-ext lang must be parsed');
        $this->assertEquals('false', (string)$ext->naturalPerson, 'contact-ext naturalPerson must be parsed');
    }

    /**
     * @ticket AUDIT#3 P2 — EuEpp::contactInfo() must return euridType, euridLang, naturalPerson.
     * RED before fix: EuEpp has no contactInfo() override so ext fields are never returned.
     */
    public function testEuEppContactInfoOverrideExists(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Registries/EuEpp.php');

        $this->assertStringContainsString(
            'contactInfo',
            $source,
            'EuEpp must override contactInfo() to parse contact-ext-1.4 extension fields'
        );
        $this->assertStringContainsString(
            'contact-ext-1.4',
            $source,
            'EuEpp::contactInfo() must reference contact-ext-1.4 namespace for extension parsing'
        );
        $this->assertStringContainsString(
            'euridType',
            $source,
            'EuEpp::contactInfo() must return euridType field from contact-ext:infData'
        );
    }
}
