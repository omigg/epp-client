<?php

namespace Pinga\Tembo\Tests\Eurid;

use PHPUnit\Framework\TestCase;
use Pinga\Tembo\Registries\EuEpp;

/**
 * @ticket AUDIT#4 P2 — EuEpp::contactCheck() throws exception; should delegate to base.
 */
class ContactCheckTest extends TestCase
{
    public function testContactCheckDoesNotThrowBeforeLogin(): void
    {
        $epp = new EuEpp();
        $result = $epp->contactCheck(['contact' => ['c123']]);
        $this->assertIsArray($result);
        $this->assertEquals(2002, $result['code']);
    }

    /**
     * RED before fix: with isLoggedIn=true, EuEpp throws instead of delegating to base.
     * After fix (remove contactCheck override): base class handles it normally.
     */
    public function testContactCheckWithLoggedInStateDoesNotThrow(): void
    {
        $epp = new EuEpp();

        // Force logged-in state via reflection to test the throw branch
        $ref = new \ReflectionProperty(EuEpp::class, 'isLoggedIn');
        $ref->setAccessible(true);
        $ref->setValue($epp, true);

        // Should NOT throw; it will fail at writeRequest (no connection) but
        // that throws a different exception — not "Contact check is not supported!"
        try {
            $result = $epp->contactCheck(['contact' => ['c123']]);
            $this->assertIsArray($result);
        } catch (\Pinga\Tembo\Exception\EppException $e) {
            $this->assertStringNotContainsString(
                'not supported',
                $e->getMessage(),
                'contactCheck must not throw "not supported" — EURid supports standard contact check'
            );
        } catch (\TypeError $e) {
            // Expected: no socket connected; base class tried to write → TypeError on null resource
            $this->assertStringNotContainsString('not supported', $e->getMessage());
        }
    }
}
