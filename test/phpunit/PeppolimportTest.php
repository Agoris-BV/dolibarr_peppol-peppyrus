<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Tests of class/peppolimport.class.php (since 2.16.1), with a stand-in for the database.
 */

use PHPUnit\Framework\TestCase;

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
require_once dirname(__DIR__, 2).'/class/peppolimport.class.php';

// The constructor reads DOL_VERSION; the bootstrap does not load filefunc.inc.php. Since Dolibarr 22 it is defined in
// version.inc.php (no side effects); before, in filefunc.inc.php as a plain string.
if (!defined('DOL_VERSION')) {
	if (is_file(DOL_DOCUMENT_ROOT.'/version.inc.php')) {
		require_once DOL_DOCUMENT_ROOT.'/version.inc.php';
	} elseif (preg_match("/define\\('DOL_VERSION', '([^']+)'\\)/", (string) file_get_contents(DOL_DOCUMENT_ROOT.'/filefunc.inc.php'), $m)) {
		define('DOL_VERSION', $m[1]);
	}
}

/**
 * Tests of Peppolimport
 */
class PeppolimportTest extends TestCase
{
	/**
	 * Stand-in for the database: a query with $failOn in the SQL fails, a SELECT gives the rows of $rows
	 *
	 * @param string            $failOn Part of the SQL on which the query fails ('' = never)
	 * @param array<int,object> $rows   Rows
	 * @return DoliDBMysqli
	 */
	private function database($failOn, $rows = array())
	{
		$db = $this->createMock(DoliDBMysqli::class);
		$db->method('escape')->willReturnArgument(0);
		$db->method('lasterror')->willReturn('simulated database error');
		$db->method('query')->willReturnCallback(function ($sql) use ($failOn) {
			return ($failOn !== '' && strpos($sql, $failOn) !== false) ? false : 'res';
		});
		$db->method('fetch_object')->willReturnCallback(function () use (&$rows) {
			return $rows ? array_shift($rows) : false;
		});
		return $db;
	}

	/**
	 * Searching on the Peppol id of the message: a failed query is an error (-1), not "not found" (0). Before, both gave
	 * -1 and the fetch from the access point then imported the document a second time.
	 *
	 * @return void
	 */
	public function testFetchByPeppolIdDatabaseError()
	{
		$pi = new \custom\peppolpeppyrus\Peppolimport($this->database('peppolid='));
		$this->assertSame(-1, $pi->fetch(0, null, 'msg-1'));
		$this->assertSame('simulated database error', $pi->error);

		$this->assertSame(0, (new \custom\peppolpeppyrus\Peppolimport($this->database('')))->fetch(0, null, 'msg-1'), 'unknown message: not found');
	}

	/**
	 * The PDF shown in the card of an incoming document is embedded with attachment=0.
	 * Without it document.php forces a download each time the card is opened (fixed in 2.17.1).
	 *
	 * @return void
	 */
	public function testCardEmbedsPdfInline()
	{
		$card = (string) file_get_contents(dirname(__DIR__, 2) . '/peppolimport_card.php');
		$this->assertSame(1, preg_match_all('/<object data=/', $card), 'one embedded PDF');
		$this->assertMatchesRegularExpression('/\\$tmpout = DOL_URL_ROOT\.\'\/document\.php\?modulepart=peppolpeppyrus&amp;attachment=0&amp;/', $card);
	}
}
