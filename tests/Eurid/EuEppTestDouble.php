<?php

namespace Pinga\Tembo\Tests\Eurid;

use Pinga\Tembo\Registries\EuEpp;

final class EuEppTestDouble extends EuEpp
{
    /** @var list<string> */
    private array $responses;

    /** @var list<string> */
    public array $requests = array();

    /**
     * @param list<string> $responses
     */
    public function __construct(array $responses = array(), bool $loggedIn = true)
    {
        parent::__construct();

        $this->responses = $responses ?: array(self::successResponse());
        $this->isLoggedIn = $loggedIn;
        $this->prefix = 'test';
    }

    public function writeRequest($xml)
    {
        $this->requests[] = $xml;
        $responseXml = array_shift($this->responses) ?: self::successResponse();

        return new \SimpleXMLElement($responseXml);
    }

    public static function successResponse(int $code = 1000, string $message = 'Command completed successfully'): string
    {
        $escapedMessage = htmlspecialchars($message, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <response>
    <result code="' . $code . '">
      <msg>' . $escapedMessage . '</msg>
    </result>
  </response>
</epp>';
    }
}
