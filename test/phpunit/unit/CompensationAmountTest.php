<?php
/**
 * Standalone unit tests for the compensation amount checks
 *
 * Run with: phpunit test/phpunit/unit/CompensationAmountTest.php
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../lib/clientpayfourn.lib.php';

/**
 * Class CompensationAmountTest
 */
class CompensationAmountTest extends TestCase
{
	/**
	 * Two invoices compensate up to the smallest remaining amount
	 *
	 * @return void
	 */
	public function testInvoices()
	{
		$max = compensationMaxAmount(300.0, 120.0);
		$this->assertSame(120.0, $max);
		$this->assertTrue(compensationAmountIsAllowed(120.0, $max));
		$this->assertTrue(compensationAmountIsAllowed(50.0, $max));
		$this->assertFalse(compensationAmountIsAllowed(120.01, $max));
		$this->assertFalse(compensationAmountIsAllowed(0.0, $max));
		$this->assertFalse(compensationAmountIsAllowed(-50.0, $max));
	}

	/**
	 * Two credit notes compensate with a negative amount, down to the remaining amount closest to zero
	 *
	 * @return void
	 */
	public function testCreditNotes()
	{
		$max = compensationMaxAmount(-80.0, -200.0);
		$this->assertSame(-80.0, $max);
		$this->assertTrue(compensationAmountIsAllowed(-80.0, $max));
		$this->assertTrue(compensationAmountIsAllowed(-30.0, $max));
		$this->assertFalse(compensationAmountIsAllowed(-80.01, $max));
		$this->assertFalse(compensationAmountIsAllowed(30.0, $max));
	}

	/**
	 * Nothing can be compensated when one invoice is paid or when both are owed the same party
	 *
	 * @return void
	 */
	public function testNothingToCompensate()
	{
		$this->assertSame(0.0, compensationMaxAmount(100.0, -100.0));
		$this->assertSame(0.0, compensationMaxAmount(0.0, 100.0));
		$this->assertFalse(compensationAmountIsAllowed(10.0, 0.0));
		$this->assertFalse(compensationAmountIsAllowed(-10.0, 0.0));
	}
}
