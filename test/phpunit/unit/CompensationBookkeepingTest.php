<?php
/**
 * Standalone unit tests for the compensation entries
 *
 * Run with: phpunit test/phpunit/unit/CompensationBookkeepingTest.php
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../lib/clientpayfourn.lib.php';

if (!class_exists('AccountingJournal')) {
	/**
	 * Mock AccountingJournal
	 */
	class AccountingJournal
	{
		public $code = 'OD';
		public $label = 'Miscellaneous';

		/**
		 * @param	mixed	$db	Database
		 */
		public function __construct($db)
		{
		}

		/**
		 * @param	mixed	$id	Id
		 * @return	int
		 */
		public function fetch($id)
		{
			return 1;
		}
	}
}

if (!class_exists('BookKeeping')) {
	/**
	 * Mock BookKeeping keeping the created lines
	 */
	class BookKeeping
	{
		/** @var BookKeeping[] */
		public static $created = array();

		/**
		 * @param	mixed	$db	Database
		 */
		public function __construct($db)
		{
		}

		/**
		 * @param	mixed	$user	User
		 * @return	int
		 */
		public function create($user)
		{
			self::$created[] = $this;
			return 1;
		}
	}
}

if (!class_exists('FactureFournisseur')) {
	/**
	 * Mock FactureFournisseur
	 */
	class FactureFournisseur
	{
		public $ref = 'SI1';

		/**
		 * @param	int	$withpicto	With picto
		 * @return	string
		 */
		public function getNomUrl($withpicto)
		{
			return $this->ref;
		}
	}
}

if (!class_exists('Facture')) {
	/**
	 * Mock Facture
	 */
	class Facture
	{
		public $ref = 'IN1';

		/**
		 * @param	int	$withpicto	With picto
		 * @return	string
		 */
		public function getNomUrl($withpicto)
		{
			return $this->ref;
		}
	}
}

/**
 * Class CompensationBookkeepingTest
 */
class CompensationBookkeepingTest extends TestCase
{
	/**
	 * Each line keeps the subledger account of its side, whatever the sign of the amount
	 *
	 * @return void
	 */
	public function testSubledgerAccountFollowsTheSide()
	{
		$this->mockGlobals();
		$thirdparty = (object) array('code_client' => 'CU1', 'code_fournisseur' => 'SU1', 'code_compta_client' => '411CU1', 'code_compta_fournisseur' => '401SU1', 'name' => 'Both');
		$supplieraccount = (object) array('ref' => '401', 'label' => 'Suppliers');
		$customeraccount = (object) array('ref' => '411', 'label' => 'Customers');

		foreach (array(60.0, -60.0) as $amount) {
			BookKeeping::$created = array();
			createBookKeeping(0, new FactureFournisseur(), new Facture(), $supplieraccount, $thirdparty, $amount, 'REF', 1, 4);
			createBookKeeping(0, new Facture(), new FactureFournisseur(), $customeraccount, $thirdparty, -$amount, 'REF', 1, 4);

			list($supplierline, $customerline) = BookKeeping::$created;
			$this->assertSame('401SU1', $supplierline->subledger_account);
			$this->assertSame('SU1', $supplierline->thirdparty_code);
			$this->assertSame('411CU1', $customerline->subledger_account);
			$this->assertSame('CU1', $customerline->thirdparty_code);
		}
	}

	/**
	 * The preview shows the account, subledger account, label, debit and credit that are recorded
	 *
	 * @return void
	 */
	public function testPreviewShowsTheRecordedEntry()
	{
		$this->mockGlobals();
		$thirdparty = (object) array('code_client' => 'CU1', 'code_fournisseur' => 'SU1', 'code_compta_client' => '411CU1', 'code_compta_fournisseur' => '401SU1', 'name' => 'Both');
		$supplieraccount = (object) array('ref' => '401', 'label' => 'Suppliers');
		$customeraccount = (object) array('ref' => '411', 'label' => 'Customers');

		foreach (array(500.0, -80.0) as $amount) {
			$entries = array(
				array(new FactureFournisseur(), new Facture(), $supplieraccount, $amount),
				array(new Facture(), new FactureFournisseur(), $customeraccount, -$amount),
			);
			foreach ($entries as list($invoice, $counterpart, $account, $mt)) {
				BookKeeping::$created = array();
				createBookKeeping(0, $invoice, $counterpart, $account, $thirdparty, $mt, 'REF', 1, 4);
				$line = BookKeeping::$created[0];

				ob_start();
				printBookKeeping(0, $invoice, $counterpart, $account, $thirdparty, $mt);
				$preview = ob_get_clean();

				$this->assertStringContainsString('<td>'.$line->numero_compte.'</td><td>'.$line->subledger_account.'</td><td>'.$line->label_operation.'</td><td>'.$line->debit.'</td><td>'.$line->credit.'</td>', $preview);
			}
		}
	}

	/**
	 * @return void
	 */
	private function mockGlobals()
	{
		global $langs, $conf, $user;
		$langs = new class {
			/**
			 * @param	string	$key	Key
			 * @return	string
			 */
			public function trans($key)
			{
				return $key;
			}

			/**
			 * @param	string	$key	Key
			 * @return	string
			 */
			public function transnoentities($key)
			{
				return $key;
			}
		};
		$conf = (object) array('entity' => 1);
		$user = (object) array('id' => 1);
	}
}
