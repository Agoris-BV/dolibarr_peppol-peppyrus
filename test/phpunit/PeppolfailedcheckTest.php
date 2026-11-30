<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Tests of class/peppolfailedcheck.class.php (since 2.16.2), with a stand-in for the database.
 */

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2).'/class/peppolfailedcheck.class.php';

/**
 * Tests of PeppolFailedCheck
 */
class PeppolfailedcheckTest extends TestCase
{
	/**
	 * A failed query "already reported?" stops the check with an error. Before, every failed invoice was reported again,
	 * with a second log line and agenda event (text check of the source).
	 *
	 * @return void
	 */
	public function testReportedQueryChecked()
	{
		$code = (string) file_get_contents(dirname(__DIR__, 2).'/class/peppolfailedcheck.class.php');
		$this->assertMatchesRegularExpression("/status = 'FAILED'.*?\\\$resql = \\\$this->db->query\\(\\\$sql\\);\\s*if \\(!\\\$resql\\) \\{[^}]*return -1;/s", $code);
	}
}
