<?php
/**
 * Namingo EPP Client
 *
 * (c) 2023–2026 Namingo Team (https://namingo.org)
 * Based on https://github.com/xpanel/epp-bundle by Lilian Rudenco
 *
 * MIT License
 */

namespace Pinga\Tembo\Registries;

use Pinga\Tembo\Epp;
use Pinga\Tembo\EppRegistryInterface;
use Pinga\Tembo\Exception\EppException;
use Pinga\Tembo\Exception\EppNotConnectedException;

class EuEpp extends Epp
{
    protected function addLoginObjects(\XMLWriter $xml): void
    {
        $xml->writeElement('objURI', 'urn:ietf:params:xml:ns:domain-1.0');
        $xml->writeElement('objURI', 'urn:ietf:params:xml:ns:contact-1.0');
        $xml->writeElement('objURI', 'http://www.eurid.eu/xml/epp/dnsQuality-2.0');
        $xml->writeElement('objURI', 'http://www.eurid.eu/xml/epp/nsgroup-1.1');
        $xml->writeElement('objURI', 'http://www.eurid.eu/xml/epp/keygroup-1.1');
        $xml->writeElement('objURI', 'http://www.eurid.eu/xml/epp/registrarFinance-1.0');
        $xml->writeElement('objURI', 'http://www.eurid.eu/xml/epp/registrarHitPoints-1.0');
        $xml->writeElement('objURI', 'http://www.eurid.eu/xml/epp/registrationLimit-1.1');
        $xml->writeElement('objURI', 'http://www.eurid.eu/xml/epp/dnssecEligibility-1.0');
    }

    protected function addLoginExtensions(\XMLWriter $xml): void
    {
        $xml->startElement('svcExtension');
        $xml->writeElement('extURI', 'http://www.eurid.eu/xml/epp/contact-ext-1.4');
        $xml->writeElement('extURI', 'http://www.eurid.eu/xml/epp/domain-ext-2.6');
        $xml->writeElement('extURI', 'urn:ietf:params:xml:ns:secDNS-1.1');
        $xml->writeElement('extURI', 'http://www.eurid.eu/xml/epp/idn-1.0');
        $xml->writeElement('extURI', 'http://www.eurid.eu/xml/epp/authInfo-1.1');
        $xml->writeElement('extURI', 'http://www.eurid.eu/xml/epp/poll-1.2');
        $xml->writeElement('extURI', 'http://www.eurid.eu/xml/epp/homoglyph-1.0');
        $xml->endElement(); // svcExtension
    }

    /**
     * connect
     *
     * EURid override: EURid EPP authenticates by clID/pw over TLS (plus IP
     * allowlisting) and does NOT require a client certificate. The base
     * Epp::connect() always injects 'local_cert'/'local_pk' into the SSL
     * context; PHP treats an empty string as a (missing) cert file path and
     * aborts with "Unable to set local cert chain file ''". Here the cert,
     * key, passphrase and cafile are added only when non-empty, so a cert-less
     * connection works while certificate auth is still fully supported.
     */
    public function connect($params = array())
    {
        $host = (string) ($params['host'] ?? '');
        $port = (int) ($params['port'] ?? 700);
        $timeout = (int) ($params['timeout'] ?? 30);
        $tls = (string) ($params['tls'] ?? '1.2');
        $bind = $params['bind'] ?? false;
        $bindip = (string) ($params['bindip'] ?? '');

        if ($tls !== '1.3' && $tls !== '1.2' && $tls !== '1.1') {
            throw new EppException('Invalid TLS version specified.');
        }

        $ssl = [
            'verify_peer' => (bool) ($params['verify_peer'] ?? false),
            'verify_peer_name' => (bool) ($params['verify_peer_name'] ?? false),
            'allow_self_signed' => (bool) ($params['allow_self_signed'] ?? true),
            'min_tls_version' => $tls,
        ];

        // Only set these when provided — an empty value aborts the TLS handshake.
        foreach (['cafile', 'local_cert', 'local_pk', 'passphrase'] as $sslKey) {
            if (!empty($params[$sslKey])) {
                $ssl[$sslKey] = (string) $params[$sslKey];
            }
        }

        $opts = ['ssl' => $ssl];
        if ($bind) {
            $opts['socket'] = ['bindto' => $bindip];
        }

        $context = stream_context_create($opts);
        $this->resource = stream_socket_client(
            "tls://{$host}:{$port}",
            $errno,
            $errmsg,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (!$this->resource) {
            throw new EppException("Cannot connect to server '{$host}': {$errmsg}");
        }

        return $this->readResponse();
    }

    private function xmlEscape($value): string
    {
        return htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function pregReplacement($value): string
    {
        return strtr((string)$value, array('\\' => '\\\\', '$' => '\\$'));
    }

    /**
     * writeRequest override — surface EURid's <extValue><reason> on errors.
     *
     * The base Epp::writeRequest() throws only the bare <result><msg> on a 2xxx
     * response, which hides the specific reason EURid returns (e.g. *why* a
     * domainCreate is rejected by a data-management policy). We keep the identical
     * transport but enrich the thrown message via resultErrorMessage().
     */
    public function writeRequest($xml)
    {
        $this->_request_log($xml);
        if (fwrite($this->resource, pack('N', (strlen($xml) + 4)) . $xml) === false) {
            throw new EppException('Error writing to the connection.');
        }
        $responseXml = $this->readResponse();
        // Try to load the XML without namespace first
        $r = simplexml_load_string($responseXml);
        if ($r === false || !isset($r->response)) {
            // If loading without namespace fails, try loading with the epp namespace
            $r = simplexml_load_string($responseXml, null, 0, 'epp', true);
        }
        if ($r === false) {
            throw new EppException('Error parsing the XML response.');
        }
        if (isset($r->response->result) && (int)$r->response->result->attributes()->code >= 2000) {
            throw new EppException($this->resultErrorMessage($r->response->result));
        }
        return $r;
    }

    /**
     * Build an error message from an EPP <result>: the <msg> plus any
     * <extValue><reason> entries EURid attaches to explain the rejection.
     */
    protected function resultErrorMessage(\SimpleXMLElement $result): string
    {
        $msg = trim((string)$result->msg);

        $reasons = array();
        foreach ($result->extValue as $extValue) {
            $reason = trim((string)$extValue->reason);
            if ($reason !== '') {
                $reasons[] = $reason;
            }
        }

        return $reasons === array() ? $msg : $msg . ' — ' . implode('; ', $reasons);
    }

    /**
     * hostCheck
     */
    public function hostCheck($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        throw new EppException("Host is not supported!");
    }

    /**
     * hostInfo
     */
    public function hostInfo($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        throw new EppException("Host is not supported!");
    }

    /**
     * hostCreate
     */
    public function hostCreate($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        throw new EppException("Host is not supported!");
    }
    
    /**
     * hostUpdate
     */
    public function hostUpdate($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        throw new EppException("Host is not supported!");
    }

    /**
     * hostDelete
     */
    public function hostDelete($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        throw new EppException("Host is not supported!");
    }

    /**
     * contactInfo
     *
     * Extends the base contactInfo() to also parse the contact-ext-1.4:infData
     * extension returned by EURid (type, lang, naturalPerson).
     */
    public function contactInfo($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }

        $return = array();
        try {
            $from = $to = array();
            $from[] = '/{{ id }}/';
            $to[] = htmlspecialchars($params['contact']);
            $from[] = '/{{ authInfo }}/';
            $authInfo = '';
            if (isset($params['authInfoPw'])) {
                $authInfo = '<contact:authInfo>' . "\n"
                    . '<contact:pw>' . $this->xmlEscape($params['authInfoPw']) . '</contact:pw>' . "\n"
                    . '</contact:authInfo>';
            }
            $to[] = $this->pregReplacement($authInfo);
            $from[] = '/{{ clTRID }}/';
            $microtime = str_replace('.', '', round(microtime(1), 3));
            $to[] = htmlspecialchars($this->prefix . '-contact-info-' . $microtime);
            $from[] = "/<\w+:\w+>\s*<\/\w+:\w+>\s+/ims";
            $to[] = '';
            $xml = preg_replace($from, $to, '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="urn:ietf:params:xml:ns:epp-1.0 epp-1.0.xsd">
  <command>
    <info>
      <contact:info xmlns:contact="urn:ietf:params:xml:ns:contact-1.0">
        <contact:id>{{ id }}</contact:id>
        {{ authInfo }}
      </contact:info>
    </info>
    <clTRID>{{ clTRID }}</clTRID>
  </command>
</epp>');
            $response = $this->writeRequest($xml);
            $code = (int)$response->response->result->attributes()->code;
            $msg = (string)$response->response->result->msg;
            $r = $response->response->resData->children('urn:ietf:params:xml:ns:contact-1.0')->infData[0];

            foreach ($r->postalInfo as $e) {
                $name = (string)$e->name;
                $org = (string)$e->org;
                $street1 = $street2 = $street3 = '';
                for ($i = 0; $i <= 2; $i++) {
                    ${'street' . ($i + 1)} = (string)$e->addr->street[$i];
                }
                $city = (string)$e->addr->city;
                $state = (string)$e->addr->sp;
                $postal = (string)$e->addr->pc;
                $country = (string)$e->addr->cc;
            }
            $id = (string)$r->id;
            $status = array();
            $i = 0;
            foreach ($r->status as $e) {
                $i++;
                $status[$i] = (string)$e->attributes()->s;
            }
            $roid = (string)$r->roid;
            $voice = (string)$r->voice;
            $fax = (string)$r->fax;
            $email = (string)$r->email;
            $clID = (string)$r->clID;
            $crID = (string)$r->crID;
            $crDate = (string)$r->crDate;
            $upID = (string)$r->upID;
            $upDate = (string)$r->upDate;
            $authInfo = (string)$r->authInfo->pw;

            // Parse EURid contact-ext-1.4 extension
            $euridType = $euridLang = $naturalPerson = '';
            if (isset($response->response->extension)) {
                $ext = $response->response->extension->children('http://www.eurid.eu/xml/epp/contact-ext-1.4');
                if (isset($ext->infData)) {
                    $euridType = (string)$ext->infData->type;
                    $euridLang = (string)$ext->infData->lang;
                    $naturalPerson = (string)$ext->infData->naturalPerson;
                }
            }

            $return = array(
                'id' => $id,
                'roid' => $roid,
                'code' => $code,
                'status' => $status,
                'msg' => $msg,
                'name' => $name,
                'org' => $org,
                'street1' => $street1,
                'street2' => $street2,
                'street3' => $street3,
                'city' => $city,
                'state' => $state,
                'postal' => $postal,
                'country' => $country,
                'voice' => $voice,
                'fax' => $fax,
                'email' => $email,
                'clID' => $clID,
                'crID' => $crID,
                'crDate' => $crDate,
                'upID' => $upID,
                'upDate' => $upDate,
                'authInfo' => $authInfo,
                'euridType' => $euridType,
                'euridLang' => $euridLang,
                'naturalPerson' => $naturalPerson,
            );
        } catch (\Exception $e) {
            $return = array(
                'error' => $e->getMessage()
            );
        }

        return $return;
    }

    /**
     * contactCreate
     */
    public function contactCreate($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        $return = array();
        try {
            $from = $to = array();
            $from[] = '/{{ id }}/';
            $to[] = htmlspecialchars($params['id']);
            $from[] = '/{{ type }}/';
            $to[] = htmlspecialchars($params['euType']);
            $from[] = '/{{ name }}/';
            $to[] = htmlspecialchars($params['firstname'] . ' ' . $params['lastname']);
            $from[] = '/{{ org }}/';
            $to[] = htmlspecialchars($params['companyname']);
            $isNatural = htmlspecialchars($params['companyname']) ? 'false' : 'true';
            $from[] = '/{{ isNatural }}/';
            $to[] = $isNatural;
            $from[] = '/{{ street1 }}/';
            $to[] = htmlspecialchars($params['address1']);
            $from[] = '/{{ street2 }}/';
            $to[] = htmlspecialchars($params['address2']);
            $from[] = '/{{ street3 }}/';
            $street3 = (isset($params['address3']) ? $params['address3'] : '');
            $to[] = htmlspecialchars($street3);
            $from[] = '/{{ city }}/';
            $to[] = htmlspecialchars($params['city']);
            $from[] = '/{{ state }}/';
            $to[] = htmlspecialchars($params['state']);
            $from[] = '/{{ postcode }}/';
            $to[] = htmlspecialchars($params['postcode']);
            $from[] = '/{{ country }}/';
            $to[] = htmlspecialchars($params['country']);
            $from[] = '/{{ phonenumber }}/';
            $to[] = htmlspecialchars($params['fullphonenumber']);
            $from[] = '/{{ email }}/';
            $to[] = htmlspecialchars($params['email']);
            $from[] = '/{{ authInfo }}/';
            $to[] = htmlspecialchars($params['authInfoPw']);
            $from[] = '/{{ clTRID }}/';
            $microtime = str_replace('.', '', round(microtime(1), 3));
            $to[] = htmlspecialchars($this->prefix . '-contact-create-' . $microtime);
            $from[] = "/<\w+:\w+>\s*<\/\w+:\w+>\s+/ims";
            $to[] = '';
            $xml = preg_replace($from, $to, '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="urn:ietf:params:xml:ns:epp-1.0 epp-1.0.xsd">
  <command>
    <create>
      <contact:create
       xmlns:contact="urn:ietf:params:xml:ns:contact-1.0">
        <contact:id>{{ id }}</contact:id>
        <contact:postalInfo type="loc">
          <contact:name>{{ name }}</contact:name>
          <contact:org>{{ org }}</contact:org>
          <contact:addr>
            <contact:street>{{ street1 }}</contact:street>
            <contact:street>{{ street2 }}</contact:street>
            <contact:street>{{ street3 }}</contact:street>
            <contact:city>{{ city }}</contact:city>
            <contact:sp>{{ state }}</contact:sp>
            <contact:pc>{{ postcode }}</contact:pc>
            <contact:cc>{{ country }}</contact:cc>
          </contact:addr>
        </contact:postalInfo>
        <contact:voice>{{ phonenumber }}</contact:voice>
        <contact:fax></contact:fax>
        <contact:email>{{ email }}</contact:email>
        <contact:authInfo>
          <contact:pw>{{ authInfo }}</contact:pw>
        </contact:authInfo>
      </contact:create>
    </create>
      <extension>
        <contact-ext:create xmlns:contact-ext="http://www.eurid.eu/xml/epp/contact-ext-1.4">
          <contact-ext:type>{{ type }}</contact-ext:type>
          <contact-ext:lang>en</contact-ext:lang>
          <contact-ext:naturalPerson>{{ isNatural }}</contact-ext:naturalPerson>
        </contact-ext:create>
      </extension>
    <clTRID>{{ clTRID }}</clTRID>
  </command>
</epp>');
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $r = $r->response->resData->children('urn:ietf:params:xml:ns:contact-1.0')->creData;
            $id = (string)$r->id;

            $return = array(
                'code' => $code,
                'msg' => $msg,
                'id' => $id
            );
        } catch (\Exception $e) {
            $return = array(
                'error' => $e->getMessage()
            );
        }

        return $return;
    }

    /**
     * contactUpdate
     */
    public function contactUpdate($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        $return = array();
        try {
            $from = $to = array();
            $from[] = '/{{ id }}/';
            $to[] = htmlspecialchars($params['id']);
            $from[] = '/{{ name }}/';
            $to[] = htmlspecialchars($params['firstname'] . ' ' . $params['lastname']);
            $from[] = '/{{ org }}/';
            $to[] = htmlspecialchars($params['companyname']);
            $from[] = '/{{ street1 }}/';
            $to[] = htmlspecialchars($params['address1']);
            $from[] = '/{{ street2 }}/';
            $to[] = htmlspecialchars($params['address2']);
            $from[] = '/{{ street3 }}/';
            $street3 = (isset($params['address3']) ? $params['address3'] : '');
            $to[] = htmlspecialchars($street3);
            $from[] = '/{{ city }}/';
            $to[] = htmlspecialchars($params['city']);
            $from[] = '/{{ state }}/';
            $to[] = htmlspecialchars($params['state']);
            $from[] = '/{{ postcode }}/';
            $to[] = htmlspecialchars($params['postcode']);
            $from[] = '/{{ country }}/';
            $to[] = htmlspecialchars($params['country']);
            $from[] = '/{{ voice }}/';
            $to[] = htmlspecialchars($params['fullphonenumber']);
            $from[] = '/{{ email }}/';
            $to[] = htmlspecialchars($params['email']);
            $from[] = '/{{ clTRID }}/';
            $microtime = str_replace('.', '', round(microtime(1), 3));
            $to[] = htmlspecialchars($this->prefix . '-contact-update-' . $microtime);
            $from[] = "/<\w+:\w+>\s*<\/\w+:\w+>\s+/ims";
            $to[] = '';
            $xml = preg_replace($from, $to, '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="urn:ietf:params:xml:ns:epp-1.0 epp-1.0.xsd">
  <command>
    <update>
      <contact:update xmlns:contact="urn:ietf:params:xml:ns:contact-1.0" xsi:schemaLocation="urn:ietf:params:xml:ns:contact-1.0 contact-1.0.xsd">
        <contact:id>{{ id }}</contact:id>
        <contact:chg>
          <contact:postalInfo type="loc">
            <contact:name>{{ name }}</contact:name>
            <contact:org>{{ org }}</contact:org>
            <contact:addr>
              <contact:street>{{ street1 }}</contact:street>
              <contact:street>{{ street2 }}</contact:street>
              <contact:street>{{ street3 }}</contact:street>
              <contact:city>{{ city }}</contact:city>
              <contact:sp>{{ state }}</contact:sp>
              <contact:pc>{{ postcode }}</contact:pc>
              <contact:cc>{{ country }}</contact:cc>
            </contact:addr>
          </contact:postalInfo>
          <contact:voice>{{ voice }}</contact:voice>
          <contact:fax></contact:fax>
          <contact:email>{{ email }}</contact:email>
        </contact:chg>
      </contact:update>
    </update>
    <extension>
      <contact-ext:update xmlns:contact-ext="http://www.eurid.eu/xml/epp/contact-ext-1.4">
        <contact-ext:chg/>
      </contact-ext:update>
    </extension>
    <clTRID>{{ clTRID }}</clTRID>
  </command>
</epp>');
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;

            $return = array(
                'code' => $code,
                'msg' => $msg
            );
        } catch (\Exception $e) {
            $return = array(
                'error' => $e->getMessage()
            );
        }

        return $return;
    }

    /**
     * domainCheckClaims
     */
    public function domainCheckClaims($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }

        throw new EppException("Launch extension not supported!");
    }

    /**
     * domainCheckFee
     */
    public function domainCheckFee($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }

        throw new EppException("Fee extension not supported!");
    }

    /**
     * domainInfo
     */
    public function domainInfo($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }

        $return = array();
        try {
            $from = $to = array();
            $from[] = '/{{ domainname }}/';
            $to[] = htmlspecialchars($params['domainname']);
            $from[] = '/{{ authInfo }}/';
            $authInfo = '';
            if (!empty($params['authInfoPw'])) {
                $authInfo = '<domain:authInfo>' . "\n"
                    . '<domain:pw>' . $this->xmlEscape($params['authInfoPw']) . '</domain:pw>' . "\n"
                    . '</domain:authInfo>';
            }
            $to[] = $this->pregReplacement($authInfo);
            $from[] = '/{{ clTRID }}/';
            $microtime = str_replace('.', '', round(microtime(1), 3));
            $to[] = htmlspecialchars($this->prefix . '-domain-info-' . $microtime);
            $from[] = "/<\w+:\w+>\s*<\/\w+:\w+>\s+/ims";
            $to[] = '';
            $xml = preg_replace($from, $to, '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="urn:ietf:params:xml:ns:epp-1.0 epp-1.0.xsd">
  <command>
    <info>
      <domain:info
       xmlns:domain="urn:ietf:params:xml:ns:domain-1.0"
       xsi:schemaLocation="urn:ietf:params:xml:ns:domain-1.0 domain-1.0.xsd">
        <domain:name hosts="all">{{ domainname }}</domain:name>
        {{ authInfo }}
      </domain:info>
    </info>
    <clTRID>{{ clTRID }}</clTRID>
  </command>
</epp>');
            $response = $this->writeRequest($xml);
            $code = (int)$response->response->result->attributes()->code;
            $msg = (string)$response->response->result->msg;
            $r = $response->response->resData->children('urn:ietf:params:xml:ns:domain-1.0')->infData;
            $name = (string)$r->name;
            $roid = (string)$r->roid;
            $status = array();
            $i = 0;
            foreach ($r->status as $e) {
                $i++;
                $status[$i] = (string)$e->attributes()->s;
            }
            $registrant = (string)$r->registrant;
            $contact = array();
            $i = 0;
            foreach ($r->contact as $e) {
                $i++;
                $contact[$i]['type'] = (string)$e->attributes()->type;
                $contact[$i]['id'] = (string)$e;
            }
            $ns = array();
            $i = 0;
            foreach (($r->ns->hostAttr ?? []) as $hostAttr) {
                $i++;
                $ns[$i] = (string)$hostAttr;
            }
            $host = array();
            $i = 0;
            foreach ($r->host as $hostname) {
                $i++;
                $host[$i] = (string)$hostname;
            }
            $clID = (string)$r->clID;
            $crID = (string)$r->crID;
            $crDate = (string)$r->crDate;
            $upID = (string)$r->upID;
            $upDate = (string)$r->upDate;
            $exDate = (string)$r->exDate;
            $trDate = (string)$r->trDate;
            $authInfo = (string)$r->authInfo->pw;

            // Parse domain-ext-2.6:infData extension
            $onHold = $reserved = $quarantined = $suspended = $seized = $delayed = 'false';
            $maxExtensionPeriod = '';
            $registrantCountry = '';
            $onsiteContacts = [];
            $nsgroups = [];
            $keygroup = '';
            $deletionDate = '';
            if (isset($response->response->extension)) {
                $ext = $response->response->extension->children('http://www.eurid.eu/xml/epp/domain-ext-2.6');
                if (isset($ext->infData)) {
                    $inf = $ext->infData;
                    $onHold = (string)$inf->onHold;
                    $reserved = (string)$inf->reserved;
                    $quarantined = (string)$inf->quarantined;
                    $suspended = (string)$inf->suspended;
                    $seized = (string)$inf->seized;
                    $delayed = (string)$inf->delayed;
                    $maxExtensionPeriod = (string)$inf->maxExtensionPeriod;
                    $registrantCountry = (string)$inf->registrantCountry;
                    $deletionDate = (string)$inf->deletionDate;
                    foreach ($inf->contact as $c) {
                        if ((string)$c->attributes()->type === 'onsite') {
                            $onsiteContacts[] = (string)$c;
                        }
                    }
                    foreach ($inf->nsgroup as $ng) {
                        $nsgroups[] = (string)$ng;
                    }
                    $keygroup = (string)$inf->keygroup;
                }
            }

            $return = array(
                'code' => $code,
                'msg' => $msg,
                'name' => $name,
                'roid' => $roid,
                'status' => $status,
                'registrant' => $registrant,
                'contact' => $contact,
                'ns' => $ns,
                'host' => $host,
                'clID' => $clID,
                'crID' => $crID,
                'crDate' => $crDate,
                'upID' => $upID,
                'upDate' => $upDate,
                'exDate' => $exDate,
                'trDate' => $trDate,
                'authInfo' => $authInfo,
                'onHold' => $onHold,
                'reserved' => $reserved,
                'quarantined' => $quarantined,
                'suspended' => $suspended,
                'seized' => $seized,
                'delayed' => $delayed,
                'maxExtensionPeriod' => $maxExtensionPeriod,
                'registrantCountry' => $registrantCountry,
                'onsiteContacts' => $onsiteContacts,
                'nsgroups' => $nsgroups,
                'keygroup' => $keygroup,
                'deletionDate' => $deletionDate,
            );
        } catch (\Exception $e) {
            $return = array(
                'error' => $e->getMessage()
            );
        }

        return $return;
    }

    /**
     * domainUpdateNS
     */
    public function domainUpdateNS($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }

        $return = array();
        try {
            $add = $rem = array();
            $extAddItems = array();
            $extRemItems = array();

            foreach ((array)($params['nsgroups_add'] ?? []) as $ng) {
                $extAddItems[] = '<domain-ext:nsgroup>' . htmlspecialchars($ng) . '</domain-ext:nsgroup>';
            }
            foreach ((array)($params['nsgroups_rem'] ?? []) as $ng) {
                $extRemItems[] = '<domain-ext:nsgroup>' . htmlspecialchars($ng) . '</domain-ext:nsgroup>';
            }
            foreach ((array)($params['keygroups_add'] ?? []) as $kg) {
                $extAddItems[] = '<domain-ext:keygroup>' . htmlspecialchars($kg) . '</domain-ext:keygroup>';
            }
            foreach ((array)($params['keygroups_rem'] ?? []) as $kg) {
                $extRemItems[] = '<domain-ext:keygroup>' . htmlspecialchars($kg) . '</domain-ext:keygroup>';
            }

            if (array_key_exists('nss', $params)) {
                $from = $to = array();
                $from[] = '/{{ name }}/';
                $to[] = htmlspecialchars($params['domainname']);
                $from[] = '/{{ clTRID }}/';
                $clTRID = str_replace('.', '', round(microtime(1), 3));
                $to[] = htmlspecialchars($this->prefix . '-domain-info-' . $clTRID);
                $xml = preg_replace($from, $to, '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
        <epp xmlns="urn:ietf:params:xml:ns:epp-1.0"
          xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
          xsi:schemaLocation="urn:ietf:params:xml:ns:epp-1.0 epp-1.0.xsd">
          <command>
            <info>
              <domain:info
               xmlns:domain="urn:ietf:params:xml:ns:domain-1.0"
               xsi:schemaLocation="urn:ietf:params:xml:ns:domain-1.0 domain-1.0.xsd">
                <domain:name hosts="all">{{ name }}</domain:name>
              </domain:info>
            </info>
            <clTRID>{{ clTRID }}</clTRID>
          </command>
        </epp>');
                $r = $this->writeRequest($xml);
                $r = $r->response->resData->children('urn:ietf:params:xml:ns:domain-1.0')->infData;

                $currentNs = array();
                foreach ($r->ns->hostAttr as $hostAttr) {
                    $hostName = (string)$hostAttr->hostName;
                    $ipv4 = '';
                    $ipv6 = '';

                    foreach ($hostAttr->hostAddr as $hostAddr) {
                        $ipType = (string)$hostAddr->attributes()->ip;
                        if ($ipType === 'v4') {
                            $ipv4 = (string)$hostAddr;
                        } elseif ($ipType === 'v6') {
                            $ipv6 = (string)$hostAddr;
                        }
                    }

                    $currentNs[$hostName] = array_filter(array(
                        'hostName' => $hostName,
                        'ipv4' => $ipv4,
                        'ipv6' => $ipv6
                    ));
                }

                $desiredHostNames = array();
                foreach ((array)$params['nss'] as $ns) {
                    if (is_array($ns)) {
                        if (empty($ns['hostName'])) {
                            throw new \InvalidArgumentException('Nameserver hostName is required.');
                        }
                        $desiredHostNames[] = $ns['hostName'];
                    } else {
                        $desiredHostNames[] = $ns;
                    }
                }

                foreach ((array)$params['nss'] as $ns) {
                    if (is_array($ns)) {
                        $hostName = $ns['hostName'];
                        $ipv4 = $ns['ipv4'] ?? '';
                        $ipv6 = $ns['ipv6'] ?? '';
                        $nsKey = $hostName . ($ipv4 ? "|v4:$ipv4" : '') . ($ipv6 ? "|v6:$ipv6" : '');

                        if (!isset($currentNs[$hostName]) || $currentNs[$hostName] != $ns) {
                            $add[$nsKey] = $ns;
                        }
                    } elseif (!isset($currentNs[$ns])) {
                        $add[$ns] = array('hostName' => $ns);
                    }
                }

                foreach ($currentNs as $hostName => $nsData) {
                    if (!in_array($hostName, $desiredHostNames, true)) {
                        $rem[$hostName] = $nsData;
                    }
                }
            }

            if (!empty($add) || !empty($rem) || !empty($extAddItems) || !empty($extRemItems)) {
                $from = $to = array();
                $addXml = '';
                foreach ($add as $ns) {
                    $addXml .= '<domain:hostAttr>';
                    $addXml .= '<domain:hostName>' . htmlspecialchars($ns['hostName']) . '</domain:hostName>';
                    if (!empty($ns['ipv4'])) {
                        $addXml .= '<domain:hostAddr ip="v4">' . htmlspecialchars($ns['ipv4']) . '</domain:hostAddr>';
                    }
                    if (!empty($ns['ipv6'])) {
                        $addXml .= '<domain:hostAddr ip="v6">' . htmlspecialchars($ns['ipv6']) . '</domain:hostAddr>';
                    }
                    $addXml .= '</domain:hostAttr>' . "\n";
                }

                $from[] = '/{{ add }}/';
                $to[] = (empty($addXml) ? '' : "<domain:add><domain:ns>\n{$addXml}</domain:ns></domain:add>\n");

                $remXml = '';
                foreach ($rem as $ns) {
                    $remXml .= '<domain:hostAttr>';
                    $remXml .= '<domain:hostName>' . htmlspecialchars($ns['hostName']) . '</domain:hostName>';
                    if (!empty($ns['ipv4'])) {
                        $remXml .= '<domain:hostAddr ip="v4">' . htmlspecialchars($ns['ipv4']) . '</domain:hostAddr>';
                    }
                    if (!empty($ns['ipv6'])) {
                        $remXml .= '<domain:hostAddr ip="v6">' . htmlspecialchars($ns['ipv6']) . '</domain:hostAddr>';
                    }
                    $remXml .= '</domain:hostAttr>' . "\n";
                }

                $from[] = '/{{ rem }}/';
                $to[] = (empty($remXml) ? '' : "<domain:rem><domain:ns>\n{$remXml}</domain:ns></domain:rem>\n");

                // Build domain-ext:update for nsgroup/keygroup changes
                $extBlock = '';
                if (!empty($extAddItems) || !empty($extRemItems)) {
                    $extBlock = '<extension><domain-ext:update xmlns:domain-ext="http://www.eurid.eu/xml/epp/domain-ext-2.6">';
                    if (!empty($extAddItems)) {
                        $extBlock .= '<domain-ext:add>' . implode('', $extAddItems) . '</domain-ext:add>';
                    }
                    if (!empty($extRemItems)) {
                        $extBlock .= '<domain-ext:rem>' . implode('', $extRemItems) . '</domain-ext:rem>';
                    }
                    $extBlock .= '</domain-ext:update></extension>';
                }
                $from[] = '/{{ domain_ext_update }}/';
                $to[] = $extBlock;

                $from[] = '/{{ name }}/';
                $to[] = htmlspecialchars($params['domainname']);
                $from[] = '/{{ clTRID }}/';
                $clTRID = str_replace('.', '', round(microtime(1), 3));
                $to[] = htmlspecialchars($this->prefix . '-domain-updateNS-' . $clTRID);

                $xml = preg_replace($from, $to, '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
        <epp xmlns="urn:ietf:params:xml:ns:epp-1.0"
          xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
          xsi:schemaLocation="urn:ietf:params:xml:ns:epp-1.0 epp-1.0.xsd">
          <command>
            <update>
              <domain:update
               xmlns:domain="urn:ietf:params:xml:ns:domain-1.0"
               xsi:schemaLocation="urn:ietf:params:xml:ns:domain-1.0 domain-1.0.xsd">
                <domain:name>{{ name }}</domain:name>
            {{ add }}
            {{ rem }}
              </domain:update>
            </update>
            {{ domain_ext_update }}
            <clTRID>{{ clTRID }}</clTRID>
          </command>
        </epp>');
                $r = $this->writeRequest($xml);
                $code = (int)$r->response->result->attributes()->code;
                $msg = (string)$r->response->result->msg;

                $return = array(
                    'code' => $code,
                    'msg' => $msg
                );
            }
        } catch (\Exception $e) {
            $return = array(
                'error' => $e->getMessage()
            );
        }

        return $return;
    }

    /**
     * domainUpdateContact
     */
    public function domainUpdateContact($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        $return = array();
        try {
            $from = $to = array();
            $from[] = '/{{ name }}/';
            $to[] = htmlspecialchars($params['domainname']);
            if ($params['contacttype'] === 'registrant') {
                $from[] = '/{{ add }}/';
                $to[] = '';
                $from[] = '/{{ rem }}/';
                $to[] = '';
                $from[] = '/{{ chg }}/';
                $to[] = '<domain:chg><domain:registrant>' . htmlspecialchars($params['new_contactid']) . '</domain:registrant></domain:chg>' . "\n";
            } elseif ($params['contacttype'] === 'onsite' || $params['contacttype'] === 'reseller') {
                // EURid onsite/reseller contacts live in the domain-ext:update extension
                $from[] = '/{{ add }}/';
                $to[] = '';
                $from[] = '/{{ rem }}/';
                $to[] = '';
                $from[] = '/{{ chg }}/';
                $to[] = '';
            } else {
                $from[] = '/{{ add }}/';
                $to[] = '<domain:add><domain:contact type="' . htmlspecialchars($params['contacttype']) . '">' . htmlspecialchars($params['new_contactid']) . '</domain:contact></domain:add>' . "\n";
                $from[] = '/{{ rem }}/';
                $to[] = '<domain:rem><domain:contact type="' . htmlspecialchars($params['contacttype']) . '">' . htmlspecialchars($params['old_contactid']) . '</domain:contact></domain:rem>' . "\n";
                $from[] = '/{{ chg }}/';
                $to[] = '';
            }

            // Build domain-ext:update for onsite/reseller contacts
            $extBlock = '';
            if ($params['contacttype'] === 'onsite' || $params['contacttype'] === 'reseller') {
                $type = htmlspecialchars($params['contacttype']);
                $extAddXml = !empty($params['new_contactid'])
                    ? '<domain-ext:add><domain-ext:contact type="' . $type . '">' . htmlspecialchars($params['new_contactid']) . '</domain-ext:contact></domain-ext:add>'
                    : '';
                $extRemXml = !empty($params['old_contactid'])
                    ? '<domain-ext:rem><domain-ext:contact type="' . $type . '">' . htmlspecialchars($params['old_contactid']) . '</domain-ext:contact></domain-ext:rem>'
                    : '';
                if ($extAddXml || $extRemXml) {
                    $extBlock = '<extension><domain-ext:update xmlns:domain-ext="http://www.eurid.eu/xml/epp/domain-ext-2.6">'
                        . $extAddXml . $extRemXml
                        . '</domain-ext:update></extension>';
                }
            }
            $from[] = '/{{ domain_ext_update }}/';
            $to[] = $extBlock;

            $from[] = '/{{ clTRID }}/';
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $to[] = htmlspecialchars($this->prefix . '-domain-updateContact-' . $clTRID);
            $from[] = "/<\w+:\w+>\s*<\/\w+:\w+>\s+/ims";
            $to[] = '';
            $xml = preg_replace($from, $to, '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0"
      xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:schemaLocation="urn:ietf:params:xml:ns:epp-1.0 epp-1.0.xsd">
 <command>
   <update>
     <domain:update
           xmlns:domain="urn:ietf:params:xml:ns:domain-1.0"
           xsi:schemaLocation="urn:ietf:params:xml:ns:domain-1.0 domain-1.0.xsd">
       <domain:name>{{ name }}</domain:name>
       {{ add }}
       {{ rem }}
       {{ chg }}
     </domain:update>
   </update>
   {{ domain_ext_update }}
   <clTRID>{{ clTRID }}</clTRID>
 </command>
</epp>');
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;

            $return = array(
                'code' => $code,
                'msg' => $msg
            );
        } catch (\Exception $e) {
            $return = array(
                'error' => $e->getMessage()
            );
        }

        return $return;
    }

    /**
     * domainCreate
     */
    public function domainCreate($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }

        $return = array();
        try {
            $from = $to = array();
            $from[] = '/{{ name }}/';
            $to[] = htmlspecialchars($params['domainname']);
            $from[] = '/{{ period }}/';
            $to[] = (int)($params['period']);
            if (isset($params['nss'])) {
                $text = '';
                foreach ($params['nss'] as $hostAttr) {
                    $text .= '<domain:hostAttr>';
                    $text .= '<domain:hostName>' . htmlspecialchars($hostAttr['hostName']) . '</domain:hostName>';
                    if (!empty($hostAttr['ipv4'])) {
                        $text .= '<domain:hostAddr ip="v4">' . htmlspecialchars($hostAttr['ipv4']) . '</domain:hostAddr>';
                    }
                    if (!empty($hostAttr['ipv6'])) {
                        $text .= '<domain:hostAddr ip="v6">' . htmlspecialchars($hostAttr['ipv6']) . '</domain:hostAddr>';
                    }
                    
                    $text .= '</domain:hostAttr>' . "\n";
                }
                $from[] = '/{{ hostAttr }}/';
                $to[] = $text;
            } else {
                $from[] = '/{{ hostAttr }}/';
                $to[] = '';
            }
            $from[] = '/{{ registrant }}/';
            $to[] = htmlspecialchars($params['registrant']);
            $text = '';
            foreach ($params['contacts'] as $contactType => $contactID) {
                if ($contactType == 'billing' || $contactType == 'tech') {
                    $text .= '<domain:contact type="' . $contactType . '">' . $contactID . '</domain:contact>' . "\n";
                }
            }
            $from[] = '/{{ contacts }}/';
            $to[] = $text;
            $from[] = '/{{ authInfoPw }}/';
            $to[] = htmlspecialchars($params['authInfoPw']);

            // Build domain-ext-2.6:create extension (onsite contacts, nsgroups, keygroup)
            $extCreate = '';
            if (!empty($params['onsite']) || !empty($params['nsgroups']) || !empty($params['keygroup'])) {
                $extCreate .= '<extension><domain-ext:create xmlns:domain-ext="http://www.eurid.eu/xml/epp/domain-ext-2.6">';
                foreach ((array)($params['onsite'] ?? []) as $onsiteId) {
                    $extCreate .= '<domain-ext:contact type="onsite">' . htmlspecialchars($onsiteId) . '</domain-ext:contact>';
                }
                foreach ((array)($params['nsgroups'] ?? []) as $ng) {
                    $extCreate .= '<domain-ext:nsgroup>' . htmlspecialchars($ng) . '</domain-ext:nsgroup>';
                }
                if (!empty($params['keygroup'])) {
                    $extCreate .= '<domain-ext:keygroup>' . htmlspecialchars($params['keygroup']) . '</domain-ext:keygroup>';
                }
                $extCreate .= '</domain-ext:create></extension>';
            }
            $from[] = '/{{ domain_ext_create }}/';
            $to[] = $extCreate;

            $from[] = '/{{ clTRID }}/';
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $to[] = htmlspecialchars($this->prefix . '-domain-create-' . $clTRID);
            $from[] = "/<\w+:\w+>\s*<\/\w+:\w+>\s+/ims";
            $to[] = '';
            $xml = preg_replace($from, $to, '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="urn:ietf:params:xml:ns:epp-1.0 epp-1.0.xsd">
  <command>
    <create>
      <domain:create
       xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">
        <domain:name>{{ name }}</domain:name>
        <domain:period unit="y">{{ period }}</domain:period>
        <domain:ns>
          {{ hostAttr }}
        </domain:ns>
        <domain:registrant>{{ registrant }}</domain:registrant>
        {{ contacts }}
        <domain:authInfo>
          <domain:pw>{{ authInfoPw }}</domain:pw>
        </domain:authInfo>
      </domain:create>
    </create>
    {{ domain_ext_create }}
    <clTRID>{{ clTRID }}</clTRID>
  </command>
</epp>');
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $r = $r->response->resData->children('urn:ietf:params:xml:ns:domain-1.0')->creData;
            $name = (string)$r->name;
            $crDate = (string)$r->crDate;
            $exDate = (string)$r->exDate;

            $return = array(
                'code' => $code,
                'msg' => $msg,
                'name' => $name,
                'crDate' => $crDate,
                'exDate' => $exDate
            );
        } catch (\Exception $e) {
            $return = array(
                'error' => $e->getMessage()
            );
        }

        return $return;
    }
    
    /**
     * domainCreateDNSSEC
     *
     * Params:
     *   domainname, period, registrant, contacts (assoc: type=>id), authInfoPw,
     *   nss (optional array of hostAttr), dnssec (array of records).
     *
     * Each dnssec record is either:
     *   dsData:  ['keyTag'=>..., 'alg'=>..., 'digestType'=>..., 'digest'=>...]
     *   keyData: ['flags'=>..., 'protocol'=>..., 'alg'=>..., 'pubKey'=>...]
     */
    public function domainCreateDNSSEC($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }

        $return = array();
        try {
            $from = $to = array();
            $from[] = '/{{ name }}/';
            $to[] = htmlspecialchars($params['domainname']);
            $from[] = '/{{ period }}/';
            $to[] = (int)($params['period']);
            if (isset($params['nss'])) {
                $text = '';
                foreach ($params['nss'] as $hostAttr) {
                    $text .= '<domain:hostAttr>';
                    $text .= '<domain:hostName>' . htmlspecialchars($hostAttr['hostName']) . '</domain:hostName>';
                    if (!empty($hostAttr['ipv4'])) {
                        $text .= '<domain:hostAddr ip="v4">' . htmlspecialchars($hostAttr['ipv4']) . '</domain:hostAddr>';
                    }
                    if (!empty($hostAttr['ipv6'])) {
                        $text .= '<domain:hostAddr ip="v6">' . htmlspecialchars($hostAttr['ipv6']) . '</domain:hostAddr>';
                    }
                    $text .= '</domain:hostAttr>' . "\n";
                }
                $from[] = '/{{ hostAttr }}/';
                $to[] = $text;
            } else {
                $from[] = '/{{ hostAttr }}/';
                $to[] = '';
            }
            $from[] = '/{{ registrant }}/';
            $to[] = htmlspecialchars($params['registrant']);
            $contactsText = '';
            foreach ((array)($params['contacts'] ?? []) as $contactType => $contactID) {
                if ($contactType === 'billing' || $contactType === 'tech') {
                    $contactsText .= '<domain:contact type="' . $contactType . '">' . htmlspecialchars($contactID) . '</domain:contact>' . "\n";
                }
            }
            $from[] = '/{{ contacts }}/';
            $to[] = $contactsText;
            $from[] = '/{{ authInfoPw }}/';
            $to[] = htmlspecialchars($params['authInfoPw']);

            // Build DNSSEC records — supports both dsData and keyData formats
            $dnssecText = '';
            foreach ((array)($params['dnssec'] ?? []) as $rec) {
                if (isset($rec['pubKey'])) {
                    $dnssecText .= '<secDNS:keyData>'
                        . '<secDNS:flags>' . (int)$rec['flags'] . '</secDNS:flags>'
                        . '<secDNS:protocol>' . (int)$rec['protocol'] . '</secDNS:protocol>'
                        . '<secDNS:alg>' . (int)$rec['alg'] . '</secDNS:alg>'
                        . '<secDNS:pubKey>' . htmlspecialchars($rec['pubKey']) . '</secDNS:pubKey>'
                        . '</secDNS:keyData>' . "\n";
                } else {
                    $dnssecText .= '<secDNS:dsData>'
                        . '<secDNS:keyTag>' . (int)$rec['keyTag'] . '</secDNS:keyTag>'
                        . '<secDNS:alg>' . (int)$rec['alg'] . '</secDNS:alg>'
                        . '<secDNS:digestType>' . (int)$rec['digestType'] . '</secDNS:digestType>'
                        . '<secDNS:digest>' . htmlspecialchars($rec['digest']) . '</secDNS:digest>'
                        . '</secDNS:dsData>' . "\n";
                }
            }
            $from[] = '/{{ dnssec_data }}/';
            $to[] = $dnssecText;

            $from[] = '/{{ clTRID }}/';
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $to[] = htmlspecialchars($this->prefix . '-domain-createDNSSEC-' . $clTRID);
            $from[] = "/<\w+:\w+>\s*<\/\w+:\w+>\s+/ims";
            $to[] = '';
            $xml = preg_replace($from, $to, '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="urn:ietf:params:xml:ns:epp-1.0 epp-1.0.xsd">
  <command>
    <create>
      <domain:create
       xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">
        <domain:name>{{ name }}</domain:name>
        <domain:period unit="y">{{ period }}</domain:period>
        <domain:ns>
          {{ hostAttr }}
        </domain:ns>
        <domain:registrant>{{ registrant }}</domain:registrant>
        {{ contacts }}
        <domain:authInfo>
          <domain:pw>{{ authInfoPw }}</domain:pw>
        </domain:authInfo>
      </domain:create>
    </create>
    <extension>
      <secDNS:create xmlns:secDNS="urn:ietf:params:xml:ns:secDNS-1.1">
        {{ dnssec_data }}
      </secDNS:create>
    </extension>
    <clTRID>{{ clTRID }}</clTRID>
  </command>
</epp>');
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $r = $r->response->resData->children('urn:ietf:params:xml:ns:domain-1.0')->creData;
            $name = (string)$r->name;
            $crDate = (string)$r->crDate;
            $exDate = (string)$r->exDate;

            $return = array(
                'code' => $code,
                'msg' => $msg,
                'name' => $name,
                'crDate' => $crDate,
                'exDate' => $exDate
            );
        } catch (\Exception $e) {
            $return = array(
                'error' => $e->getMessage()
            );
        }

        return $return;
    }
    
    /**
     * domainCreateClaims
     */
    public function domainCreateClaims($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        throw new EppException("Domain create claims is not supported!");
    }
    
    /**
     * domainCreateSunrise
     */
    public function domainCreateSunrise($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }

        throw new EppException("Launch extension not supported!");
    }

    /**
     * domainDeleteScheduled
     *
     * EURid-specific: schedule a domain deletion for a future date.
     * Params: domainname, delDate (ISO 8601, e.g. '2024-02-28T00:00:00.0Z')
     */
    public function domainDeleteScheduled($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }

        $return = array();
        try {
            $from = $to = array();
            $from[] = '/{{ name }}/';
            $to[] = htmlspecialchars($params['domainname']);
            $from[] = '/{{ delDate }}/';
            $to[] = htmlspecialchars($params['delDate']);
            $from[] = '/{{ clTRID }}/';
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $to[] = htmlspecialchars($this->prefix . '-domain-deleteScheduled-' . $clTRID);
            $xml = preg_replace($from, $to, '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="urn:ietf:params:xml:ns:epp-1.0 epp-1.0.xsd">
  <command>
    <delete>
      <domain:delete xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">
        <domain:name>{{ name }}</domain:name>
      </domain:delete>
    </delete>
    <extension>
      <domain-ext:delete xmlns:domain-ext="http://www.eurid.eu/xml/epp/domain-ext-2.6">
        <domain-ext:schedule>
          <domain-ext:delDate>{{ delDate }}</domain-ext:delDate>
        </domain-ext:schedule>
      </domain-ext:delete>
    </extension>
    <clTRID>{{ clTRID }}</clTRID>
  </command>
</epp>');
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;

            $return = array(
                'code' => $code,
                'msg' => $msg
            );
        } catch (\Exception $e) {
            $return = array(
                'error' => $e->getMessage()
            );
        }

        return $return;
    }

    /**
     * domainTransfer — EURid override
     *
     * op=request: includes domain-ext-2.6:transfer extension with registrant and contacts.
     * op=query:   standard EPP query (no authInfo or extension required).
     *
     * Params (request): domainname, authInfoPw, registrant, contacts (assoc type=>id),
     *   period (optional, int years), nss (optional hostAttr array),
     *   nsgroups (optional array), dnssec (optional keyData array).
     * Params (query): domainname.
     */
    public function domainTransfer($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }

        $op = $params['op'] ?? 'request';

        if ($op === 'query') {
            $return = [];
            try {
                $name = htmlspecialchars($params['domainname']);
                $clTRID = str_replace('.', '', round(microtime(1), 3));
                $trID = htmlspecialchars($this->prefix . '-domain-transfer-' . $clTRID);
                $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <transfer op="query">
      <domain:transfer xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">
        <domain:name>' . $name . '</domain:name>
      </domain:transfer>
    </transfer>
    <clTRID>' . $trID . '</clTRID>
  </command>
</epp>';
                $r = $this->writeRequest($xml);
                $code = (int)$r->response->result->attributes()->code;
                $msg = (string)$r->response->result->msg;
                $return = ['code' => $code, 'msg' => $msg];
                if (isset($r->response->resData)) {
                    $trnData = $r->response->resData->children('urn:ietf:params:xml:ns:domain-1.0')->trnData;
                    $return['name'] = (string)($trnData->name ?? '');
                    $return['trStatus'] = (string)($trnData->trStatus ?? '');
                }
            } catch (\Exception $e) {
                $return = ['error' => $e->getMessage()];
            }
            return $return;
        }

        // op = request
        $return = [];
        try {
            $name = htmlspecialchars($params['domainname']);
            $authPw = htmlspecialchars($params['authInfoPw']);
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $trID = htmlspecialchars($this->prefix . '-domain-transfer-' . $clTRID);

            $periodBlock = '';
            if (!empty($params['period'])) {
                $periodBlock = '<domain:period unit="y">' . (int)$params['period'] . '</domain:period>';
            }

            // domain-ext:transfer extension (registrant + contacts mandatory for EURid)
            $extParts = '';
            if (!empty($params['registrant'])) {
                $extParts .= '<domain-ext:registrant>' . htmlspecialchars($params['registrant']) . '</domain-ext:registrant>';
            }
            foreach ((array)($params['contacts'] ?? []) as $type => $id) {
                $extParts .= '<domain-ext:contact type="' . htmlspecialchars($type) . '">' . htmlspecialchars($id) . '</domain-ext:contact>';
            }
            // Optional: inline nameservers
            if (!empty($params['nss'])) {
                $nsBlock = '';
                foreach ($params['nss'] as $hostAttr) {
                    $nsBlock .= '<domain:hostAttr>';
                    $nsBlock .= '<domain:hostName>' . htmlspecialchars($hostAttr['hostName']) . '</domain:hostName>';
                    if (!empty($hostAttr['ipv4'])) {
                        $nsBlock .= '<domain:hostAddr ip="v4">' . htmlspecialchars($hostAttr['ipv4']) . '</domain:hostAddr>';
                    }
                    if (!empty($hostAttr['ipv6'])) {
                        $nsBlock .= '<domain:hostAddr ip="v6">' . htmlspecialchars($hostAttr['ipv6']) . '</domain:hostAddr>';
                    }
                    $nsBlock .= '</domain:hostAttr>';
                }
                $extParts .= '<domain-ext:ns xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">' . $nsBlock . '</domain-ext:ns>';
            }
            // Optional: nsgroups
            foreach ((array)($params['nsgroups'] ?? []) as $ng) {
                $extParts .= '<domain-ext:nsgroup>' . htmlspecialchars($ng) . '</domain-ext:nsgroup>';
            }
            // Optional: registrarReference
            if (!empty($params['registrarReference'])) {
                $extParts .= '<domain-ext:registrarReference>' . htmlspecialchars($params['registrarReference']) . '</domain-ext:registrarReference>';
            }

            $euridExt = '<domain-ext:transfer xmlns:domain-ext="http://www.eurid.eu/xml/epp/domain-ext-2.6">'
                . '<domain-ext:request>' . $extParts . '</domain-ext:request>'
                . '</domain-ext:transfer>';

            // Optional: secDNS extension
            $secDnsBlock = '';
            if (!empty($params['dnssec'])) {
                $secDnsBlock = '<secDNS:create xmlns:secDNS="urn:ietf:params:xml:ns:secDNS-1.1">';
                foreach ($params['dnssec'] as $kd) {
                    $secDnsBlock .= '<secDNS:keyData>'
                        . '<secDNS:flags>' . (int)$kd['flags'] . '</secDNS:flags>'
                        . '<secDNS:protocol>' . (int)$kd['protocol'] . '</secDNS:protocol>'
                        . '<secDNS:alg>' . (int)$kd['alg'] . '</secDNS:alg>'
                        . '<secDNS:pubKey>' . htmlspecialchars($kd['pubKey']) . '</secDNS:pubKey>'
                        . '</secDNS:keyData>';
                }
                $secDnsBlock .= '</secDNS:create>';
            }

            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <transfer op="request">
      <domain:transfer xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">
        <domain:name>' . $name . '</domain:name>
        ' . $periodBlock . '
        <domain:authInfo>
          <domain:pw>' . $authPw . '</domain:pw>
        </domain:authInfo>
      </domain:transfer>
    </transfer>
    <extension>
      ' . $euridExt . '
      ' . $secDnsBlock . '
    </extension>
    <clTRID>' . $trID . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $return = ['code' => $code, 'msg' => $msg];
            if (isset($r->response->resData)) {
                $trnData = $r->response->resData->children('urn:ietf:params:xml:ns:domain-1.0')->trnData;
                $return['name'] = (string)($trnData->name ?? '');
                $return['trStatus'] = (string)($trnData->trStatus ?? '');
            }
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    /**
     * domainUndelete — EURid cancel scheduled deletion (domain-ext:cancel)
     *
     * Sends a delete command with <domain-ext:cancel/> extension to cancel
     * a previously scheduled domain deletion.
     *
     * Params: domainname
     */
    public function domainUndelete($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $name = htmlspecialchars($params['domainname']);
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $trID = htmlspecialchars($this->prefix . '-domain-undelete-' . $clTRID);
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <delete>
      <domain:delete xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">
        <domain:name>' . $name . '</domain:name>
      </domain:delete>
    </delete>
    <extension>
      <domain-ext:delete xmlns:domain-ext="http://www.eurid.eu/xml/epp/domain-ext-2.6">
        <domain-ext:cancel/>
      </domain-ext:delete>
    </extension>
    <clTRID>' . $trID . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $return = [
                'code' => (int)$r->response->result->attributes()->code,
                'msg' => (string)$r->response->result->msg,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    /**
     * domainRestore
     */
    public function domainRestore($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        throw new EppException("Domain restore is not supported!");
    }

    /**
     * domainReport
     */
    public function domainReport($params = array())
    {
        if (!$this->isLoggedIn) {
            return array(
                'code' => 2002,
                'msg' => 'Command use error'
            );
        }
        
        throw new EppException("Domain report is not supported!");
    }

    // -------------------------------------------------------------------------
    // Poll (EURid override to parse poll-1.2:pollData extension)
    // -------------------------------------------------------------------------

    public function pollReq()
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <poll op="req"/>
    <clTRID>' . htmlspecialchars($this->prefix . '-poll-req-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $messages = (int)($r->response->msgQ->attributes()->count ?? 0);
            $last_id = (string)($r->response->msgQ->attributes()->id ?? '');
            $qDate = (string)($r->response->msgQ->qDate ?? '');
            $last_msg = (string)($r->response->msgQ->msg ?? '');

            // Parse poll-1.2:pollData extension (EURid-specific)
            $pollContext = $pollObjectType = $pollObject = $pollObjectUnicode = '';
            $pollAction = $pollCode = $pollDetail = '';
            if (isset($r->response->resData)) {
                $pollData = $r->response->resData->children('http://www.eurid.eu/xml/epp/poll-1.2')->pollData;
                if ($pollData->count() > 0) {
                    $pollContext = (string)$pollData->context;
                    $pollObjectType = (string)$pollData->objectType;
                    $pollObject = (string)$pollData->object;
                    $pollObjectUnicode = (string)$pollData->objectUnicode;
                    $pollAction = (string)$pollData->action;
                    $pollCode = (string)$pollData->code;
                    $pollDetail = (string)$pollData->detail;
                }
            }

            $return = [
                'code' => $code,
                'msg' => $msg,
                'messages' => $messages,
                'last_id' => $last_id,
                'qDate' => $qDate,
                'last_msg' => $last_msg,
                'poll_context' => $pollContext,
                'poll_objectType' => $pollObjectType,
                'poll_object' => $pollObject,
                'poll_objectUnicode' => $pollObjectUnicode,
                'poll_action' => $pollAction,
                'poll_code' => $pollCode,
                'poll_detail' => $pollDetail,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    // -------------------------------------------------------------------------
    // NS Group operations (EURid-specific, nsgroup-1.1)
    // -------------------------------------------------------------------------

    public function nsGroupCheck($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $names = is_array($params['name']) ? $params['name'] : [$params['name']];
            $nameXml = '';
            foreach ($names as $name) {
                $nameXml .= '<nsgroup:name>' . htmlspecialchars($name) . '</nsgroup:name>';
            }
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <check>
      <nsgroup:check xmlns:nsgroup="http://www.eurid.eu/xml/epp/nsgroup-1.1">'
  . $nameXml
  . '</nsgroup:check>
    </check>
    <clTRID>' . htmlspecialchars($this->prefix . '-nsgroup-check-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $groups = [];
            $chkData = $r->response->resData->children('http://www.eurid.eu/xml/epp/nsgroup-1.1')->chkData;
            foreach ($chkData->cd as $cd) {
                $availStr = (string)$cd->name->attributes()->avail;
                $groups[] = [
                    'name' => (string)$cd->name,
                    'avail' => ($availStr === 'true' || $availStr === '1'),
                    'reason' => (string)($cd->reason ?? ''),
                ];
            }
            $return = ['code' => $code, 'msg' => $msg, 'groups' => $groups];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    public function nsGroupCreate($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $nsXml = '';
            foreach ((array)($params['nss'] ?? []) as $ns) {
                $nsXml .= '<nsgroup:ns>' . htmlspecialchars($ns) . '</nsgroup:ns>';
            }
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <create>
      <nsgroup:create xmlns:nsgroup="http://www.eurid.eu/xml/epp/nsgroup-1.1">
        <nsgroup:name>' . htmlspecialchars($params['name']) . '</nsgroup:name>'
  . $nsXml
  . '</nsgroup:create>
    </create>
    <clTRID>' . htmlspecialchars($this->prefix . '-nsgroup-create-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $return = [
                'code' => (int)$r->response->result->attributes()->code,
                'msg' => (string)$r->response->result->msg,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    public function nsGroupInfo($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <info>
      <nsgroup:info xmlns:nsgroup="http://www.eurid.eu/xml/epp/nsgroup-1.1">
        <nsgroup:name>' . htmlspecialchars($params['name']) . '</nsgroup:name>
      </nsgroup:info>
    </info>
    <clTRID>' . htmlspecialchars($this->prefix . '-nsgroup-info-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $infData = $r->response->resData->children('http://www.eurid.eu/xml/epp/nsgroup-1.1')->infData;
            $nss = [];
            foreach ($infData->ns as $ns) {
                $nss[] = (string)$ns;
            }
            $return = [
                'code' => $code,
                'msg' => $msg,
                'name' => (string)$infData->name,
                'nss' => $nss,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    public function nsGroupUpdate($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $nsXml = '';
            foreach ((array)($params['nss'] ?? []) as $ns) {
                $nsXml .= '<nsgroup:ns>' . htmlspecialchars($ns) . '</nsgroup:ns>';
            }
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <update>
      <nsgroup:update xmlns:nsgroup="http://www.eurid.eu/xml/epp/nsgroup-1.1">
        <nsgroup:name>' . htmlspecialchars($params['name']) . '</nsgroup:name>'
  . $nsXml
  . '</nsgroup:update>
    </update>
    <clTRID>' . htmlspecialchars($this->prefix . '-nsgroup-update-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $return = [
                'code' => (int)$r->response->result->attributes()->code,
                'msg' => (string)$r->response->result->msg,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    public function nsGroupDelete($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <delete>
      <nsgroup:delete xmlns:nsgroup="http://www.eurid.eu/xml/epp/nsgroup-1.1">
        <nsgroup:name>' . htmlspecialchars($params['name']) . '</nsgroup:name>
      </nsgroup:delete>
    </delete>
    <clTRID>' . htmlspecialchars($this->prefix . '-nsgroup-delete-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $return = [
                'code' => (int)$r->response->result->attributes()->code,
                'msg' => (string)$r->response->result->msg,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    // -------------------------------------------------------------------------
    // Key Group operations (EURid-specific, keygroup-1.1)
    // -------------------------------------------------------------------------

    public function keyGroupCheck($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $names = is_array($params['name']) ? $params['name'] : [$params['name']];
            $nameXml = '';
            foreach ($names as $name) {
                $nameXml .= '<keygroup:name>' . htmlspecialchars($name) . '</keygroup:name>';
            }
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <check xmlns:keygroup="http://www.eurid.eu/xml/epp/keygroup-1.1">
      <keygroup:check>' . $nameXml . '</keygroup:check>
    </check>
    <clTRID>' . htmlspecialchars($this->prefix . '-keygroup-check-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $groups = [];
            $chkData = $r->response->resData->children('http://www.eurid.eu/xml/epp/keygroup-1.1')->chkData;
            foreach ($chkData->cd as $cd) {
                $availStr = (string)$cd->name->attributes()->avail;
                $groups[] = [
                    'name' => (string)$cd->name,
                    'avail' => ($availStr === 'true' || $availStr === '1'),
                    'reason' => (string)($cd->reason ?? ''),
                ];
            }
            $return = ['code' => $code, 'msg' => $msg, 'groups' => $groups];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    public function keyGroupCreate($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $keyDataXml = '';
            foreach ((array)($params['keyData'] ?? []) as $kd) {
                $keyDataXml .= '<keygroup:keyData>'
                    . '<keygroup:flags>' . (int)$kd['flags'] . '</keygroup:flags>'
                    . '<keygroup:protocol>' . (int)$kd['protocol'] . '</keygroup:protocol>'
                    . '<keygroup:alg>' . (int)$kd['alg'] . '</keygroup:alg>'
                    . '<keygroup:pubKey>' . htmlspecialchars($kd['pubKey']) . '</keygroup:pubKey>'
                    . '</keygroup:keyData>';
            }
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <create xmlns:keygroup="http://www.eurid.eu/xml/epp/keygroup-1.1">
      <keygroup:create>
        <keygroup:name>' . htmlspecialchars($params['name']) . '</keygroup:name>'
  . $keyDataXml
  . '</keygroup:create>
    </create>
    <clTRID>' . htmlspecialchars($this->prefix . '-keygroup-create-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $return = [
                'code' => (int)$r->response->result->attributes()->code,
                'msg' => (string)$r->response->result->msg,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    public function keyGroupInfo($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <info>
      <keygroup:info xmlns:keygroup="http://www.eurid.eu/xml/epp/keygroup-1.1">
        <keygroup:name>' . htmlspecialchars($params['name']) . '</keygroup:name>
      </keygroup:info>
    </info>
    <clTRID>' . htmlspecialchars($this->prefix . '-keygroup-info-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $infData = $r->response->resData->children('http://www.eurid.eu/xml/epp/keygroup-1.1')->infData;
            $keyData = [];
            foreach ($infData->keyData as $kd) {
                $keyData[] = [
                    'flags' => (string)$kd->flags,
                    'protocol' => (string)$kd->protocol,
                    'alg' => (string)$kd->alg,
                    'pubKey' => trim((string)$kd->pubKey),
                ];
            }
            $return = [
                'code' => $code,
                'msg' => $msg,
                'name' => (string)$infData->name,
                'keyData' => $keyData,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    public function keyGroupUpdate($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $keyDataXml = '';
            foreach ((array)($params['keyData'] ?? []) as $kd) {
                $keyDataXml .= '<keygroup:keyData>'
                    . '<keygroup:flags>' . (int)$kd['flags'] . '</keygroup:flags>'
                    . '<keygroup:protocol>' . (int)$kd['protocol'] . '</keygroup:protocol>'
                    . '<keygroup:alg>' . (int)$kd['alg'] . '</keygroup:alg>'
                    . '<keygroup:pubKey>' . htmlspecialchars($kd['pubKey']) . '</keygroup:pubKey>'
                    . '</keygroup:keyData>';
            }
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <update xmlns:keygroup="http://www.eurid.eu/xml/epp/keygroup-1.1">
      <keygroup:update>
        <keygroup:name>' . htmlspecialchars($params['name']) . '</keygroup:name>'
  . $keyDataXml
  . '</keygroup:update>
    </update>
    <clTRID>' . htmlspecialchars($this->prefix . '-keygroup-update-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $return = [
                'code' => (int)$r->response->result->attributes()->code,
                'msg' => (string)$r->response->result->msg,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    public function keyGroupDelete($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <delete>
      <keygroup:delete xmlns:keygroup="http://www.eurid.eu/xml/epp/keygroup-1.1">
        <keygroup:name>' . htmlspecialchars($params['name']) . '</keygroup:name>
      </keygroup:delete>
    </delete>
    <clTRID>' . htmlspecialchars($this->prefix . '-keygroup-delete-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $return = [
                'code' => (int)$r->response->result->attributes()->code,
                'msg' => (string)$r->response->result->msg,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    // -------------------------------------------------------------------------
    // Registrar info methods
    // -------------------------------------------------------------------------

    /**
     * registrarFinanceInfo — returns payment mode, balances, etc.
     */
    public function registrarFinanceInfo($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <info>
      <registrar:info xmlns:registrar="http://www.eurid.eu/xml/epp/registrarFinance-1.0"/>
    </info>
    <clTRID>' . htmlspecialchars($this->prefix . '-registrar-finance-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/registrarFinance-1.0')->infData;
            $return = [
                'code' => $code,
                'msg' => $msg,
                'paymentMode' => (string)$inf->paymentMode,
                'availableAmount' => (string)$inf->availableAmount,
                'accountBalance' => (string)$inf->accountBalance,
                'overdueAmount' => (string)$inf->overdueAmount,
                'dueAmount' => (string)$inf->dueAmount,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    /**
     * registrarHitPointsInfo — returns current and max hit points (and optional blockedUntil).
     */
    public function registrarHitPointsInfo($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <info>
      <registrar:info xmlns:registrar="http://www.eurid.eu/xml/epp/registrarHitPoints-1.0"/>
    </info>
    <clTRID>' . htmlspecialchars($this->prefix . '-registrar-hitpoints-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/registrarHitPoints-1.0')->infData;
            $return = [
                'code' => $code,
                'msg' => $msg,
                'nbrHitPoints' => (string)$inf->nbrHitPoints,
                'maxNbrHitPoints' => (string)$inf->maxNbrHitPoints,
                'blockedUntil' => (string)$inf->blockedUntil,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    /**
     * registrationLimitsInfo — returns monthly registration counts and limits.
     */
    public function registrationLimitsInfo($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <info>
      <registrar:info xmlns:registrar="http://www.eurid.eu/xml/epp/registrationLimit-1.1"/>
    </info>
    <clTRID>' . htmlspecialchars($this->prefix . '-registrar-reglimits-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/registrationLimit-1.1')->infData;
            $return = [
                'code' => $code,
                'msg' => $msg,
                'monthlyRegistrations' => (string)$inf->monthlyRegistrations,
                'maxMonthlyRegistrations' => (string)$inf->maxMonthlyRegistrations,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    // -------------------------------------------------------------------------
    // Domain quality / DNSSEC eligibility info
    // -------------------------------------------------------------------------

    /**
     * dnsQualityInfo — returns DNS quality score for a domain.
     * Params: domainname
     */
    public function dnsQualityInfo($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <info>
      <dnsQuality:info xmlns:dnsQuality="http://www.eurid.eu/xml/epp/dnsQuality-2.0">
        <dnsQuality:name>' . htmlspecialchars($params['domainname']) . '</dnsQuality:name>
      </dnsQuality:info>
    </info>
    <clTRID>' . htmlspecialchars($this->prefix . '-dnsquality-info-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/dnsQuality-2.0')->infData;
            $return = [
                'code' => $code,
                'msg' => $msg,
                'name' => (string)$inf->name,
                'checkTime' => (string)$inf->checkTime,
                'score' => (string)$inf->score,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

    /**
     * dnssecEligibilityInfo — returns DNSSEC eligibility for a domain.
     * Params: domainname
     */
    public function dnssecEligibilityInfo($params = array())
    {
        if (!$this->isLoggedIn) {
            return ['code' => 2002, 'msg' => 'Command use error'];
        }
        $return = [];
        try {
            $clTRID = str_replace('.', '', round(microtime(1), 3));
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<epp xmlns="urn:ietf:params:xml:ns:epp-1.0">
  <command>
    <info>
      <dnssecEligibility:info xmlns:dnssecEligibility="http://www.eurid.eu/xml/epp/dnssecEligibility-1.0">
        <dnssecEligibility:name>' . htmlspecialchars($params['domainname']) . '</dnssecEligibility:name>
      </dnssecEligibility:info>
    </info>
    <clTRID>' . htmlspecialchars($this->prefix . '-dnsseceligibility-info-' . $clTRID) . '</clTRID>
  </command>
</epp>';
            $r = $this->writeRequest($xml);
            $code = (int)$r->response->result->attributes()->code;
            $msg = (string)$r->response->result->msg;
            $inf = $r->response->resData->children('http://www.eurid.eu/xml/epp/dnssecEligibility-1.0')->infData;
            $return = [
                'code' => $code,
                'msg' => $msg,
                'name' => (string)$inf->name,
                'eligible' => (string)$inf->eligible,
                'msg_detail' => (string)$inf->msg,
                'eligibility_code' => (string)$inf->code,
            ];
        } catch (\Exception $e) {
            $return = ['error' => $e->getMessage()];
        }
        return $return;
    }

}
