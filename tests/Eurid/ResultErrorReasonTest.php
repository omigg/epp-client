<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;

/**
 * EuEpp surfaces EURid's <extValue><reason> on error responses.
 *
 * The base Epp::writeRequest() throws only the bare <result><msg> on a 2xxx
 * response, which hides the specific policy reason EURid returns (e.g. *why* a
 * domainCreate is rejected). EuEpp overrides writeRequest() and uses
 * resultErrorMessage() to append the reason(s), so callers see an actionable error.
 */
class ResultErrorReasonTest extends TestCase
{
    private function errorMessage(string $resultXml): string
    {
        $epp = new EuEppTestDouble();
        $m = new \ReflectionMethod($epp, 'resultErrorMessage');
        $m->setAccessible(true);

        return $m->invoke($epp, new \SimpleXMLElement($resultXml));
    }

    public function testAppendsSingleExtValueReason(): void
    {
        $msg = $this->errorMessage(
            '<result code="2308">'
            . '<msg>Data management policy violation</msg>'
            . '<extValue><value>x</value><reason>nameserver 192.0.2.10 is in a reserved range</reason></extValue>'
            . '</result>'
        );

        $this->assertStringContainsString('Data management policy violation', $msg);
        $this->assertStringContainsString('nameserver 192.0.2.10 is in a reserved range', $msg);
    }

    public function testAppendsMultipleReasons(): void
    {
        $msg = $this->errorMessage(
            '<result code="2308">'
            . '<msg>Policy violation</msg>'
            . '<extValue><reason>reason A</reason></extValue>'
            . '<extValue><reason>reason B</reason></extValue>'
            . '</result>'
        );

        $this->assertStringContainsString('reason A', $msg);
        $this->assertStringContainsString('reason B', $msg);
    }

    public function testReturnsBareMessageWhenNoExtValue(): void
    {
        $msg = $this->errorMessage('<result code="2303"><msg>Object does not exist</msg></result>');

        $this->assertSame('Object does not exist', $msg);
    }

    public function testEuEppOverridesWriteRequest(): void
    {
        $ref = new \ReflectionMethod(\Pinga\Tembo\Registries\EuEpp::class, 'writeRequest');
        $this->assertSame(
            \Pinga\Tembo\Registries\EuEpp::class,
            $ref->getDeclaringClass()->getName(),
            'EuEpp must override writeRequest() to enrich error reasons'
        );
    }
}
