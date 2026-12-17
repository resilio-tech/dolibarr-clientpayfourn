<?php
/* Copyright (C) 2024 SuperAdmin
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    clientpayfourn/lib/clientpayfourn.lib.php
 * \ingroup clientpayfourn
 * \brief   Library files with common functions for ClientPayFourn
 */

/**
 * Prepare admin pages header
 *
 * @return array
 */
function clientpayfournAdminPrepareHead()
{
	global $langs, $conf;

	// global $db;
	// $extrafields = new ExtraFields($db);
	// $extrafields->fetch_name_optionals_label('linkclientpayfourn');

	$langs->load("clientpayfourn@clientpayfourn");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/clientpayfourn/admin/setup.php", 1);
	$head[$h][1] = $langs->trans("Settings");
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dol_buildpath("/clientpayfourn/admin/about.php", 1);
	$head[$h][1] = $langs->trans("About");
	$head[$h][2] = 'about';
	$h++;

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	//$this->tabs = array(
	//	'entity:+tabname:Title:@clientpayfourn:/clientpayfourn/mypage.php?id=__ID__'
	//); // to add new tab
	//$this->tabs = array(
	//	'entity:-tabname:Title:@clientpayfourn:/clientpayfourn/mypage.php?id=__ID__'
	//); // to remove a tab
	complete_head_from_modules($conf, $langs, null, $head, $h, 'clientpayfourn@clientpayfourn');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'clientpayfourn@clientpayfourn', 'remove');

	return $head;
}


/**	
 * Create a link between a Customer invoice and a sSupplier invoice when compensating them
 *
 *	facture_id 			int 	Foreign key to Facture (Customer Invoice) Object
 *	supplier_invoice_id 	int 	Foreign key to SupplierInvoice Object
 *
 * @return 0 if KO, int > 0 (id of inserted object) if inserted successfully
 */
function createLink($date, $facture_id, $supplier_invoice_id)
{
	global $db;

	$sql = "INSERT INTO " . MAIN_DB_PREFIX . "clientpayfourn_linkclientpayfourn (fk_facture_client, fk_facture_fourn, datec)";
	$sql .= " VALUES (" . (int)$facture_id . ", " . (int)$supplier_invoice_id . ", '".date('Y-m-d', $date)."')";
	if (!$db->query($sql)) {
		return 0;
	}

	return (int) $db->last_insert_id(MAIN_DB_PREFIX . "clientpayfourn_linkclientpayfourn");
}

function createBookKeeping($date, $invoice, $counter_part, $account, $thirdparty, $mt, $ref, $fk_doc, $journal_code)
{
	global $db, $now, $langs, $user, $conf, $action;
	$accountingjournalstatic = new AccountingJournal($db);
	$accountingjournalstatic->fetch($journal_code);

	$bookkeeping = new BookKeeping($db);
	$bookkeeping->doc_date = $date;
	$bookkeeping->date_lim_reglement = $date;
	$bookkeeping->doc_ref = $ref;
	$bookkeeping->date_creation = $now;
	$bookkeeping->doc_type = 'special_clientpayfourn';//'customer_invoice';
	$bookkeeping->fk_doc = $fk_doc;
	$bookkeeping->fk_docdet = 0;
	$entry = compensationEntry($invoice, $counter_part, $thirdparty, $mt);
	$bookkeeping->thirdparty_code = $entry['thirdparty_code'];

	$bookkeeping->subledger_account = $entry['subledger_account'];
	$bookkeeping->subledger_label = $thirdparty->name;

	$bookkeeping->numero_compte = $account->ref;
	$bookkeeping->label_compte = $account->label;

	$bookkeeping->label_operation = $entry['label_operation'];
	$bookkeeping->montant = $mt;
	$bookkeeping->sens = $entry['sens'];
	$bookkeeping->debit = $entry['debit'];
	$bookkeeping->credit = $entry['credit'];
	$bookkeeping->code_journal = $accountingjournalstatic->code;
	$bookkeeping->journal_label = $langs->transnoentities($accountingjournalstatic->label);
	$bookkeeping->fk_user_author = $user->id;
	$bookkeeping->entity = $conf->entity;

	return $bookkeeping->create($user);
}

/**
 * Return the values of the compensation entry of an invoice that depend on its side and on the sign of the amount.
 */
function compensationEntry($invoice, $counter_part, $thirdparty, float $mt): array
{
	global $langs;
	$issupplierside = ($invoice instanceof FactureFournisseur);

	return array(
		'thirdparty_code' => $issupplierside ? $thirdparty->code_fournisseur : $thirdparty->code_client,
		'subledger_account' => $issupplierside ? $thirdparty->code_compta_fournisseur : $thirdparty->code_compta_client,
		'label_operation' => $langs->trans("DebtCompensation") . ' - ' . $invoice->ref . ' - ' . $counter_part->ref,
		'sens' => ($mt >= 0) ? 'D' : 'C',
		'debit' => ($mt >= 0) ? $mt : 0,
		'credit' => ($mt < 0) ? -$mt : 0,
	);
}

/**
 * Print as a table row the entry that createBookKeeping() records with the same arguments.
 */
function printBookKeeping($date, $invoice, $counter_part, $account, $thirdparty, float $mt): void
{
	global $langs, $conf;
	$entry = compensationEntry($invoice, $counter_part, $thirdparty, $mt);

	print '<tr>';
	print '<td>' . date('Y-m-d', $date) . '</td>';
	print '<td> '. $invoice->getNomUrl(1) . ' </td>';
	print '<td>' . dol_escape_htmltag($account->ref) . '</td>';
	print '<td>' . dol_escape_htmltag($entry['subledger_account']) . '</td>';
	print '<td>' . dol_escape_htmltag($entry['label_operation']) . '</td>';
	print '<td>' . price($entry['debit'], 0, $langs, 1, -1, -1, $conf->currency) . '</td>';
	print '<td>' . price($entry['credit'], 0, $langs, 1, -1, -1, $conf->currency) . '</td>';
	print '</tr>';
}

function createSupplierPayment($date, $invoice_supp, $thirdparty, $amount, $payment_mode_id)
{
	global $db, $user, $langs;
	require_once DOL_DOCUMENT_ROOT.'/fourn/class/paiementfourn.class.php';

	$payment = new PaiementFourn($db);
	$payment->datepaye = $date;
	$payment->amounts = array($invoice_supp->id => (float) $amount);
	$payment->multicurrency_code = array($invoice_supp->id => $invoice_supp->multicurrency_code);
	$payment->multicurrency_tx = array($invoice_supp->id => $invoice_supp->multicurrency_tx);
	$payment->paiementid = $payment_mode_id;
	$payment->num_payment = '';
	$payment->note_private = $langs->trans("DebtCompensation").' - '.$invoice_supp->ref;

	return $payment->create($user, 1, $thirdparty);
}

function createDiscount($invoice, $invoice_supp, $thirdparty, $amount) 
{
	global $db, $user, $langs;
	require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';

	// Create the discount
	$discount = new DiscountAbsolute($db);
	$discount->description = $langs->trans("DebtCompensation").' - '.$invoice_supp->ref;
	$discount->socid = $thirdparty->id;
	// When generalizing, reactivate on good usecases $discount->fk_facture_source = $invoice->id;
	$discount->fk_invoice_supplier_source = $invoice_supp->id;
	$discount->fk_facture_source = $invoice->id;
	$discount->amount_ht = $discount->amount_ttc = $amount;
	$discount->amount_tva = 0;
	$discount->tva_tx = 0;
	$discount->vat_src_code = '';
	$id_result = $discount->create($user);

	return $id_result;
}

/**
 * Return the largest amount two invoices can compensate: the remaining amount closest to zero when both are owed the same way (positive for invoices, negative for credit notes), 0 otherwise.
 *
 * @param	float	$remainclient	Remaining amount to pay of the customer invoice
 * @param	float	$remainsupplier	Remaining amount to pay of the supplier invoice
 * @return	float
 */
function compensationMaxAmount(float $remainclient, float $remainsupplier): float
{
	if ($remainclient > 0 && $remainsupplier > 0) {
		return min($remainclient, $remainsupplier);
	}
	if ($remainclient < 0 && $remainsupplier < 0) {
		return max($remainclient, $remainsupplier);
	}

	return 0.0;
}

/**
 * Return whether an amount can be compensated: same sign as the maximum amount and not beyond it.
 *
 * @param	float	$amount		Amount to compensate
 * @param	float	$maxamount	Maximum amount, see compensationMaxAmount()
 * @return	bool
 */
function compensationAmountIsAllowed(float $amount, float $maxamount): bool
{
	return $amount * $maxamount > 0 && abs($amount) <= abs($maxamount);
}
