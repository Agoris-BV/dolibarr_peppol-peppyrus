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
}
