<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Tests of class/ap-peppyrus.class.php: error messages of the access point (made-up responses, no network).
 */

use PHPUnit\Framework\TestCase;

require_once DOL_DOCUMENT_ROOT.'/custom/peppolpeppyrus/class/ap-peppyrus.class.php';
require_once __DIR__.'/fakedb.inc.php';

/**
 * Makes the protected method reachable for the test
 */
class ApPeppyrusTestDubbel extends \custom\peppolpeppyrus\Peppyrus
{
	/**
	 * Read an error message of the access point
	 *
	 * @param string $content Response
	 * @return string
	 */
	public function lees($content)
	{
		return $this->parseValidationError($content);
	}
}

/**
 * Peppyrus with a fixed API key, so no setting is needed (since 2.16.1)
 */
class ApPeppyrusTestSleutel extends \custom\peppolpeppyrus\Peppyrus
{
	/**
	 * @return string
	 */
	protected function getApiKey()
	{
		return 'test';
	}
}

/**
 * Peppyrus with a stand-in access point: records every request and answers from $answers (since 2.16.2)
 */
class ApPeppyrusTestAp extends ApPeppyrusTestSleutel
{
	/** @var array<int,array{0:string,1:string}> */
	public $requests = array();
	/** @var array<string,array<string,mixed>> Answer per method */
	public $answers = array();

	/**
	 * @param string   $url     URL
	 * @param string   $method  Method
	 * @param string   $body    Body
	 * @param string[] $headers Headers
	 * @return array<string,mixed>
	 */
	protected function apiRequest($url, $method, $body, $headers)
	{
		$this->requests[] = array($method, $url);
		return $this->answers[$method] ?? array('http_code' => 200, 'content' => '');
	}
}

/**
 * Text from the access point is escaped before it is shown (from the original module, #19)
 */
class ApPeppyrusTest extends TestCase
{
	/**
	 * HTML in an error message is escaped; only the line breaks added by the module stay HTML
	 *
	 * @return void
	 */
	public function testParseValidationErrorEscapes()
	{
		$ap = new ApPeppyrusTestDubbel(null);
		$uit = $ap->lees('{"message":"<b>Fout</b>","errors":["<img src=x onerror=alert(1)>"]}');
		$this->assertStringNotContainsString('<b>', $uit);
		$this->assertStringNotContainsString('<img', $uit);
		$this->assertStringContainsString('<br>- ', $uit);

		$uit = $ap->lees('<html><script>x</script>Geen JSON</html>');
		$this->assertStringNotContainsString('<script', $uit);
	}

	/**
	 * Since 2.16.1: when the database can not tell whether an Invoice Response was already processed, nothing is stored
	 * and nothing is confirmed (the response comes again). Before, it was stored a second time.
	 *
	 * @return void
	 */
	public function testInvoiceResponseDatabaseError()
	{
		$db = new PeppolTestFakeDb('peppol WHERE');
		$ap = new ApPeppyrusTestSleutel($db);
		$this->assertSame(-4, $ap->processInvoiceResponse((object) array('id' => 'abc-123')));
		$this->assertCount(1, $db->log, 'after the failed query no other query (no log line, no confirmation)');
	}

	/**
	 * Since 2.16.2: an Invoice Response that can not be stored in the Peppol log is not confirmed at the access point
	 * (it comes again). Before, it was confirmed anyway and disappeared without being in Dolibarr.
	 *
	 * @return void
	 */
	public function testInvoiceResponseNotStoredNotConfirmed()
	{
		global $db;
		$xml = peppolInvoiceResponseXml(array('id' => 'IR-1', 'date' => '2026-11-10', 'sender' => '0106:12345678', 'senderName' => 'Buyer',
			'receiver' => '0208:0475670182', 'receiverName' => 'Supplier', 'code' => 'AP', 'reason' => '', 'reasonText' => '',
			'invoiceId' => 'F2026-001', 'invoiceDate' => '2026-11-01'));
		$oldDb = $db;
		$db = new PeppolTestFakeDb('INSERT INTO');
		try {
			$ap = new ApPeppyrusTestAp($db);
			$ap->answers['GET'] = array('http_code' => 200, 'content' => (string) json_encode(array('fileContent' => base64_encode($xml))));
			$this->assertSame(-5, $ap->processInvoiceResponse((object) array('id' => 'msg-1', 'sender' => '0106:12345678')));
			$this->assertSame(array('GET'), array_column($ap->requests, 0), 'no confirmation (PATCH) after a failed store');

			// Stored: then it is confirmed
			$db = new PeppolTestFakeDb();
			$ap = new ApPeppyrusTestAp($db);
			$ap->answers['GET'] = array('http_code' => 200, 'content' => (string) json_encode(array('fileContent' => base64_encode($xml))));
			$this->assertSame(1, $ap->processInvoiceResponse((object) array('id' => 'msg-1', 'sender' => '0106:12345678')));
			$this->assertSame(array('GET', 'PATCH'), array_column($ap->requests, 0));

			// Since 2.16.3: stored, but the confirmation fails: not reported as done
			$db = new PeppolTestFakeDb();
			$ap = new ApPeppyrusTestAp($db);
			$ap->answers['GET'] = array('http_code' => 200, 'content' => (string) json_encode(array('fileContent' => base64_encode($xml))));
			$ap->answers['PATCH'] = array('http_code' => 500, 'content' => '{"message":"Server error"}');
			$this->assertSame(-6, $ap->processInvoiceResponse((object) array('id' => 'msg-1', 'sender' => '0106:12345678')));
			$this->assertSame(array('GET', 'PATCH'), array_column($ap->requests, 0));
		} finally {
			$db = $oldDb;
		}
	}

	/**
	 * Since 2.16.2, in getSupplierInvoicesList(): a failed validation of a new import stops before download and
	 * confirmation, and a known draft import is validated before it is confirmed (text check of the source).
	 *
	 * @return void
	 */
	public function testFetchValidationChecked()
	{
		$code = (string) file_get_contents(dirname(__DIR__, 2).'/class/ap-peppyrus.class.php');
		$this->assertMatchesRegularExpression('/\$res = \$pi->validate\(\$user\);\s*dol_syslog\([^;]*;\s*if \(\$res <= 0\) \{[^}]*continue;/s', $code);
		$this->assertMatchesRegularExpression('/Peppolimport::STATUS_DRAFT && \$pi->validate\(\$user\) <= 0\) \{[^}]*continue;/s', $code);
	}

	/**
	 * Since 2.16.4: an invoice that was sent, but whose message id could not be stored, is recognised from the Peppol log
	 * (so the scheduled job does not send it twice). A later FAILED line allows a new sending; a database error is not
	 * "not sent".
	 *
	 * @return void
	 */
	public function testPreviousSending()
	{
		$ap = new ApPeppyrusTestSleutel(new PeppolTestFakeDb('', array((object) array('status' => '200', 'fulldata' => '{"http_code":200,"response":{"id":"0b8e-41c2"}}'))));
		$this->assertSame('0b8e-41c2', $ap->previousSending(7));
		$ap = new ApPeppyrusTestSleutel(new PeppolTestFakeDb('', array((object) array('status' => 'FAILED', 'fulldata' => '{"folder":"FAILED"}'))));
		$this->assertSame('', $ap->previousSending(7), 'last sending failed: may be sent again');
		$ap = new ApPeppyrusTestSleutel(new PeppolTestFakeDb());
		$this->assertSame('', $ap->previousSending(7), 'never sent');
		$ap = new ApPeppyrusTestSleutel(new PeppolTestFakeDb('peppol WHERE'));
		$this->assertFalse($ap->previousSending(7), 'database error: not "not sent"');
	}

	/**
	 * Since 2.16.4: the message id on the invoice is stored with one retry, and a failure is reported (false)
	 *
	 * @return void
	 */
	public function testStoreMessageId()
	{
		$ap = new ApPeppyrusTestSleutel(new PeppolTestFakeDb());
		$invoice = new class () {
			/** @var int */
			public $id = 7;
			/** @var array<string,mixed> */
			public $array_options = array();
			/** @var string */
			public $error = '';
			/** @var int[] */
			public $answers = array(-1, 1);
			/** @var int */
			public $calls = 0;
			/**
			 * @param string $key Extra field
			 * @return int
			 */
			public function updateExtraField($key)
			{
				$this->calls++;
				return (int) array_shift($this->answers);
			}
		};
		$this->assertTrue($ap->storeMessageId($invoice, 'abc'), 'the retry works');
		$this->assertSame(2, $invoice->calls);
		$this->assertSame('abc', $invoice->array_options['options_peppol_id']);
		$invoice->answers = array(-1, -1);
		$invoice->calls = 0;
		$this->assertFalse($ap->storeMessageId($invoice, 'abc'), 'both fail: reported');
		$this->assertSame(2, $invoice->calls);
	}

	/**
	 * Since 2.16.5: one sending per invoice at a time. When the lock is taken (another request is sending it), nothing is
	 * sent: no request to the access point.
	 *
	 * @return void
	 */
	public function testSendingLocked()
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		$db = new PeppolTestFakeDb('', array((object) array('l' => 0)));
		$ap = new ApPeppyrusTestAp($db);
		$invoice = $this->createMock(Facture::class);
		$invoice->id = 7;
		$invoice->entity = 1;
		$this->assertSame(-16, $ap->sendToAccessPoint('/tmp/none.xml', $invoice));
		$this->assertSame(array(), $ap->requests, 'nothing sent');
		$this->assertStringContainsString('GET_LOCK', $db->log[0]);
	}

	/**
	 * Since 2.16.4/2.16.5: only HTTP 200 and FAILED decide whether an invoice was sent. A later attempt with an HTTP error
	 * (400, 500) does not undo an accepted sending, so it is not counted (it would send the invoice twice).
	 *
	 * @return void
	 */
	public function testPreviousSendingStatuses()
	{
		$db = new PeppolTestFakeDb();
		$ap = new ApPeppyrusTestSleutel($db);
		$ap->previousSending(7);
		$this->assertStringContainsString("status IN ('200', 'FAILED')", $db->log[0]);
		$this->assertStringContainsString('ORDER BY rowid DESC LIMIT 1', $db->log[0]);
	}
}
