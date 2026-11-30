<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Stand-in for the database in the tests (since 2.16.1): a query whose SQL contains $failOn fails; otherwise the rows
 * in $rows are returned once. Only the methods the module uses in these tests.
 */

// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
/**
 * Stand-in for DoliDB
 */
class PeppolTestFakeDb
{
	/** @var string */
	public $failOn;
	/** @var string Database type, as DoliDB (since 2.16.5, for the lock on sending) */
	public $type = 'mysqli';
	/** @var array<int,object> */
	public $rows;
	/** @var string[] */
	public $log = array();

	/**
	 * @param string            $failOn Part of the SQL on which the query fails ('' = never)
	 * @param array<int,object> $rows   Rows of the next successful SELECT
	 */
	public function __construct($failOn = '', $rows = array())
	{
		$this->failOn = $failOn;
		$this->rows = $rows;
	}

	/**
	 * @param string $sql SQL
	 * @return mixed
	 */
	public function query($sql)
	{
		$this->log[] = (string) $sql;
		return ($this->failOn !== '' && strpos($sql, $this->failOn) !== false) ? false : 'res';
	}

	/**
	 * @param mixed $res Result
	 * @return object|false
	 */
	public function fetch_object($res)
	{
		return $this->rows ? array_shift($this->rows) : false;
	}

	/**
	 * @param mixed $res Result
	 * @return int
	 */
	public function num_rows($res)
	{
		return count($this->rows);
	}

	/**
	 * @param string $s Text
	 * @return string
	 */
	public function escape($s)
	{
		return addslashes((string) $s);
	}

	/**
	 * @param string $s Text
	 * @return string
	 */
	public function escapeforlike($s)
	{
		return (string) $s;
	}

	/**
	 * @param string $table Table
	 * @return int
	 */
	public function last_insert_id($table)
	{
		return 1;
	}

	/**
	 * @return string
	 */
	public function lasterror()
	{
		return 'simulated database error';
	}
}
// phpcs:enable
