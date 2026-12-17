<?php
/* Copyright (C) 2001-2005 Rodolphe Quiedeville <rodolphe@quiedeville.org>
 * Copyright (C) 2004-2015 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2005-2012 Regis Houssin        <regis.houssin@inodbox.com>
 * Copyright (C) 2015      Jean-François Ferry	<jfefe@aternatik.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *	\file       clientpayfourn/clientpayfournindex.php
 *	\ingroup    clientpayfourn
 *	\brief      Home page of clientpayfourn top menu
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME']; $tmp2 = realpath(__FILE__); $i = strlen($tmp) - 1; $j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/custom/clientpayfourn/lib/clientpayfourn.lib.php';

require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formaccounting.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingaccount.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';

global $db, $user, $conf, $langs;

// Load translation files required by the page
$langs->loadLangs(array("bills", "clientpayfourn@clientpayfourn"));

// Security check
if (!isModEnabled('invoice') || !isModEnabled('supplier_invoice') || !isModEnabled('accounting')) {
	accessforbidden();
}
if (!$user->hasRight('facture', 'paiement')
	|| !($user->hasRight('fournisseur', 'facture', 'creer') || $user->hasRight('supplier_invoice', 'creer'))
	|| !$user->hasRight('accounting', 'mouvements', 'creer')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$facture_id = GETPOSTINT('id');
$supplier_invoice_id = GETPOSTINT('supplier_invoice_id');
$accounting_fourn = GETPOSTINT('accounting_fourn');
$accounting_client = GETPOSTINT('accounting_client');
$amount = GETPOSTFLOAT('amount', 'MT');
$date = GETPOSTINT('date');
$date_day = GETPOSTINT('dateday');
$date_month = GETPOSTINT('datemonth');
$date_year = GETPOSTINT('dateyear');
$max = 5;
$now = dol_now();

// Security check - Protection if external user
$socid = GETPOSTINT('socid');

$fourn_soc_id = 0;
$supplier_invoice = new FactureFournisseur($db);
$supplier_invoice->fetch($supplier_invoice_id);
$thirdparty_supplier = new Societe($db);
if (!empty($supplier_invoice_id)) {
	if (empty($supplier_invoice->id)) {
		setEventMessage($langs->trans("CPF_SupplierInvoiceUndefined"), 'errors');
	} else {
		$fourn_soc_id = $supplier_invoice->socid;
		$thirdparty_supplier->fetch($fourn_soc_id);
	}
}

$client_invoice = new Facture($db);
$client_invoice->fetch($facture_id);
$client_soc_id = 0;
$client_remain = 0.0;
if ($client_invoice && !empty($client_invoice->id)) {
	$client_soc_id = $client_invoice->socid;
	$client_remain = (float) $client_invoice->getRemainToPay(0);
}
$thirdparty_customer = new Societe($db);
if (!$client_soc_id) {
	setEventMessage($langs->trans("CPF_CustomerUndefined"), 'errors');
} else {
	$thirdparty_customer->fetch($client_soc_id);
}

require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingjournal.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingaccount.class.php';
require_once DOL_DOCUMENT_ROOT . '/accountancy/class/bookkeeping.class.php';

$account_supplier = new AccountingAccount($db);
$account_supplier->fetch(empty($accounting_fourn) ? getDolGlobalString('CLIENTPAYFOURN_FOURN_ACCOUNTING') : $accounting_fourn);
$account_client = new AccountingAccount($db);
$account_client->fetch(empty($accounting_client) ? getDolGlobalString('CLIENTPAYFOURN_CLIENT_ACCOUNTING') : $accounting_client);
$JOURNAL_CODE = getDolGlobalString('CLIENTPAYFOURN_JOURNAL');
$PAYMENT_MODE = getDolGlobalInt('CLIENTPAYFOURN_PAYMENT_MODE');
if (empty($JOURNAL_CODE) || empty($PAYMENT_MODE)) {
	setEventMessage($langs->trans("CPF_Misconfigured"), 'errors');
	header("Location: ".dol_buildpath('/custom/clientpayfourn/admin/setup.php', 1));
	exit;
}

if ($action && $action == 'save') {
	if (!$facture_id || !$supplier_invoice_id || !$fourn_soc_id || !$client_soc_id) {
		if (!$facture_id) {
			setEventMessage($langs->trans("CPF_CustomerInvoiceUndefined"), 'errors');
		}
		if (!$supplier_invoice_id) {
			setEventMessage($langs->trans("CPF_SupplierInvoiceUndefined"), 'errors');
		}
		if (!$fourn_soc_id) {
			setEventMessage($langs->trans("CPF_SupplierUndefined"), 'errors');
		}
		if (!$client_soc_id) {
			setEventMessage($langs->trans("CPF_CustomerUndefined"), 'errors');
		}
	} else {
		$error = 0;
		$link_id = 0;
		$id_discount = 0;

		if ($client_invoice->status != Facture::STATUS_VALIDATED) {
			$error++;
			setEventMessage($langs->trans("CPF_CustomerInvoiceNotPayable"), 'errors');
		}
		if ($supplier_invoice->status != FactureFournisseur::STATUS_VALIDATED) {
			$error++;
			setEventMessage($langs->trans("CPF_SupplierInvoiceNotPayable"), 'errors');
		}
		$max_amount = compensationMaxAmount((float) $client_invoice->getRemainToPay(0), (float) $supplier_invoice->getRemainToPay(0));
		if (!compensationAmountIsAllowed($amount, $max_amount)) {
			$error++;
			setEventMessage($langs->trans("CPF_InvalidAmount", price($max_amount, 0, $langs, 1, -1, -1, $conf->currency)), 'errors');
		}

		$db->begin();

		/* MANAGE LINK */
		$sql = "SELECT rowid FROM " . MAIN_DB_PREFIX . "clientpayfourn_linkclientpayfourn";
		$sql .= " WHERE fk_facture_client = " . (int)$facture_id . " AND fk_facture_fourn = " . (int)$supplier_invoice_id;
		$resql = $db->query($sql);
		if (!$resql) {
			$error++;
			setEventMessage($langs->trans("CPF_AntiDuplicateCheckFailed"), 'errors');
		} else {
			$already_linked = ($db->num_rows($resql) > 0);
			$db->free($resql);
			if ($already_linked) {
				$error++;
				setEventMessage($langs->trans("CPF_ExistingLink"), 'errors');
			}
		}

		if (!$error) {
			$link_id = createLink($client_invoice->date, $facture_id, $supplier_invoice_id);
			if ($link_id <= 0) {
				$error++;
				setEventMessage($langs->trans("CPF_LinkCreationError"), 'errors');
			}
		}

		/* Manage Payments */
		// Create discount from the supplier invoice
		if (!$error) {
			$id_discount = createDiscount($client_invoice, $supplier_invoice, $thirdparty_customer, $amount);
			if ($id_discount <= 0) {
				$error++;
				setEventMessage($langs->trans("CPF_DiscountCreationFailed"), 'errors');
			}
		}

		// Record the compensation on the supplier invoice, which closes it only once fully covered
		if (!$error) {
			$payment_id = createSupplierPayment($client_invoice->date, $supplier_invoice, $thirdparty_supplier, $amount, $PAYMENT_MODE);
			if ($payment_id <= 0) {
				$error++;
				setEventMessage($langs->trans("CPF_SupplierPaymentFailed"), 'errors');
			}
		}

		// Use the credit to reduce remain to pay
		if (!$error) {
			$discount = new DiscountAbsolute($db);
			if ($discount->fetch($id_discount) <= 0) {
				$error++;
				setEventMessages($discount->error, $discount->errors, 'errors');
			} elseif ($discount->link_to_invoice(0, $client_invoice->id) < 0) {
				$error++;
				setEventMessages($discount->error, $discount->errors, 'errors');
			}
		}

		if (!$error && $client_invoice->getRemainToPay(0) == 0 && $client_invoice->setPaid($user) < 0) {
			$error++;
			setEventMessages($client_invoice->error, $client_invoice->errors, 'errors');
		}

		/* MANAGE Bookeeping */
		if (!$error) {
			$ref = $client_invoice->ref . ' ' . $supplier_invoice->ref;
			$bk_1 = createBookKeeping($client_invoice->date, $supplier_invoice, $client_invoice, $account_supplier, $thirdparty_supplier, (float) $amount, $ref, $link_id, $JOURNAL_CODE);
			$bk_2 = createBookKeeping($client_invoice->date, $client_invoice, $supplier_invoice, $account_client, $thirdparty_customer, - (float) $amount, $ref, $link_id, $JOURNAL_CODE);
			if ($bk_1 < 0 || $bk_2 < 0) {
				$error++;
				setEventMessage($langs->trans("CPF_ErrorBookkeepingCreation"), 'errors');
			}
		}

		if ($error) {
			$db->rollback();
			$action = 'validate';
		} else {
			$db->commit();
			setEventMessage($langs->trans("CPF_DiscountCreated"), 'mesgs');
			setEventMessage($langs->trans("CPF_PaymentRecorded"), 'mesgs');
			setEventMessage($langs->trans("CPF_BookkeepingCreated"), 'mesgs');
			header("Location: ".dol_buildpath('/fourn/facture/card.php', 1)."?facid=" . $supplier_invoice_id);
			exit;
		}
	}
}

$form = new Form($db);
$formfile = new FormFile($db);
$form_accounting = new FormAccounting($db);

llxHeader("", $langs->trans("ClientPayFournArea"), '', '', 0, 0, '', '', '', 'mod-clientpayfourn page-index');

print load_fiche_titre($langs->trans("ClientPayFournArea"), '', 'clientpayfourn.png@clientpayfourn');

print '<div class="fichecenter">';

if ($action && $action == 'validate') {
	print '<form name="form" action="' . $_SERVER["PHP_SELF"] . '?id=' . $facture_id . '" method="post">';

	$supplier_remain = (float) $supplier_invoice->getRemainToPay(0);

	print '<h2>' . $langs->trans("CPF_RemainToPay") . '</h2>';

	print '<table style="text-align: left ;width: 100%;">';
	print '<tr>';
	print '<th></th>';
	print '<th>'. $langs->trans("Invoice"). '</th>';
	print '<th>'. $langs->trans("CPF_BeforeCompensation"). '</th>';
	print '<th>'. $langs->trans("CPF_AfterCompensation"). '</th>';
	print '</tr>';
	print '<tr>';
	print '<td>' . $langs->trans("CPF_RemainToPayByCustomer") . '</td>';
	print '<td>' . $client_invoice->getNomUrl(1) . '</td>';
	print '<td>' . price($client_remain, 0, $langs, 1, -1, -1, $conf->currency) . '</td>';
	print '<td>' . price($client_remain - $amount, 0, $langs, 1, -1, -1, $conf->currency) . '</td>';
	print '</tr>';
	print '<tr>';
	print '<td>' . $langs->trans("CPF_RemainToPayToSupplier") . '</td>';
	print '<td>' . $supplier_invoice->getNomUrl(1) . '</td>';
	print '<td>' . price($supplier_remain, 0, $langs, 1, -1, -1, $conf->currency) . '</td>';
	print '<td>' . price($supplier_remain - $amount, 0, $langs, 1, -1, -1, $conf->currency) . '</td>';
	print '</tr>';
	print '</table>';

	print '<h2>' . $langs->trans("ClientPayFournCompta") . '</h2>';

	print '<table style="text-align: left ;width: 100%;">';
	print '<tr>';
	print '<th>'. $langs->trans("Docdate"). '</th>';
	print '<th>'. $langs->trans("Piece"). '</th>';
	print '<th>'. $langs->trans("Account"). '</th>';
	print '<th>'. $langs->trans("SubledgerAccount"). '</th>';
	print '<th>'. $langs->trans("Label"). '</th>';
	print '<th>'. $langs->trans("AccountingDebit"). '</th>';
	print '<th>'. $langs->trans("AccountingCredit"). '</th>';
	print '</tr>';

	printBookKeeping($client_invoice->date, $supplier_invoice, $client_invoice, $account_supplier, $thirdparty_supplier, (float) $amount);
	printBookKeeping($client_invoice->date, $client_invoice, $supplier_invoice, $account_client, $thirdparty_customer, - (float) $amount);

	print '</table>';

	print '<input type="submit" class="button" name="submit" value="' . $langs->trans("ClientPayFournValidate") . '">';

	print '<input type="hidden" name="amount" value="' . $amount . '">';
	print '<input type="hidden" name="supplier_invoice_id" value="' . $supplier_invoice_id . '">';
	print '<input type="hidden" name="facture_id" value="' . $facture_id . '">';
	print '<input type="hidden" name="accounting_fourn" value="' . $accounting_fourn . '">';
	print '<input type="hidden" name="accounting_client" value="' . $accounting_client . '">';

	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="save">';
	print '<input type="hidden" name="id" value="' . $facture_id . '">';

	print '</form>';
} else {
	print '<form name="form" action="' . $_SERVER["PHP_SELF"] . '?id=' . $facture_id . '" method="post">';
	print '<table>';

	print '<tr>';
	print '<td>';
	print '<b>' . $langs->trans("ClientPayFournFournisseur") . '</b> ' . $langs->trans("ClientPayFournFournisseurOptional");
	print '</td>';
	print '<td>';
	print $form->select_company($socid, 'socid', '', 1);
	print '</td>';
	print '</tr>';

	print '<tr>';
	print '<td>';
	print '<b>' . $langs->trans("ClientPayFournFacture") . '</b>';
	print '</td>';
	print '<td>';

	$sql = "SELECT f.rowid, f.ref, f.datef, f.fk_soc as socid, f.fk_statut as status, f.total_ttc, f.multicurrency_code as code, f.multicurrency_total_ttc as amount FROM " . MAIN_DB_PREFIX . "facture_fourn as f";
	$sql .= " WHERE f.entity IN (" . getEntity('facture_fourn') . ")";
	if ($socid) $sql .= " AND f.fk_soc = " . ((int)$socid);
	$sql .= " ORDER BY f.datef DESC";
	$resql = $db->query($sql);
	$list = array();
	$list_select = array();
	$supplier_invoice_static = new FactureFournisseur($db);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$list_select[$obj->rowid] = $obj->ref . ' - ' . dol_print_date($db->jdate($obj->datef), 'day') . ' - ' . price($obj->amount, 0, $conf->global->MAIN_MONNAIE) . ' ' . $obj->code;
			$supplier_remain = 0.0;
			if ($obj->status == FactureFournisseur::STATUS_VALIDATED) {
				$supplier_invoice_static->id = $obj->rowid;
				$supplier_invoice_static->status = $obj->status;
				$supplier_invoice_static->total_ttc = $obj->total_ttc;
				$supplier_remain = (float) $supplier_invoice_static->getRemainToPay(0);
			}
			$supplier_inv_data[$obj->rowid] = compensationMaxAmount($client_remain, $supplier_remain);
		}
		$db->free($resql);
	}

	print $form->selectarray('supplier_invoice_id', $list_select, $supplier_invoice_id, 1);

	print "<script>
		// Pass the PHP JSON to a JavaScript variable
		var jsArray =" . json_encode($supplier_inv_data) . "
		</script>";

	print '</td>';
	print '</tr>';

	print '<tr>';
	print '<td>';
	print '<b>' . $langs->trans("ClientPayFournFactureClientCompta") . '</b>';
	print '</td>';
	print '<td>';
	$client_code = isset($conf->global->CLIENTPAYFOURN_CLIENT_ACCOUNTING) ? $conf->global->CLIENTPAYFOURN_CLIENT_ACCOUNTING : 0;
	print $form_accounting->select_account($client_code, 'accounting_client', 1);
	print '</td>';
	print '</tr>';

	print '<tr>';
	print '<td>';
	print '<b>' . $langs->trans("ClientPayFournFactureFournCompta") . '</b>';
	print '</td>';
	print '<td>';
	$fourn_code = isset($conf->global->CLIENTPAYFOURN_FOURN_ACCOUNTING) ? $conf->global->CLIENTPAYFOURN_FOURN_ACCOUNTING : 0;
	print $form_accounting->select_account($fourn_code, 'accounting_fourn', 1);
	print '</td>';
	print '</tr>';

	$mnt = empty($client_remain) ? $amount : $client_remain;
	print '<tr>';
	print '<td>';
	print '<b>' . $langs->trans("Amount") . '</b>';
	print '</td>';
	print '<td>';
	print '<input type="number" value="'.$mnt.'" id="amount" name="amount" step="0.01"/>';
	print '</td>';
	print '</tr>';

	print '<tr>';
	print '<td>';
	print '<b>' . $langs->trans("Date") . '</b>';
	print '</td>';
	print '<td>';
	print $form->selectDate($now, 'date');
	print '</td>';
	print '</tr>';

	print '<tr>';
	print '<td>';
	print '</td>';
	print '<td>';
	// Button send
	print '<input type="submit" class="button" name="submit" value="' . $langs->trans("ClientPayFournButtonLink") . '">';
	print '</td>';
	print '</tr>';

	print '</table>';

	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="validate">';
	print '<input type="hidden" name="id" value="' . $facture_id . '">';

	print '</form>';

	print '<script type="text/javascript">';
	print '$(document).ready(function() {';
	print '	$("#socid").change(function() {';
	print '		window.location.href = "/custom/clientpayfourn/clientpayfournindex.php?id=' . $facture_id . '&socid=" + $("#socid").val();';
	print '	});';
	// Manage dynamic field amount update
	print '	console.log("Doneee");';
	print ' $("#supplier_invoice_id").change(function() {';
	print '		console.log("RUUUn");';
	print '		var selectedIndex = $(this).val();';
    print '		var amountValue = Number(jsArray[selectedIndex]);';
    print '		$("#amount").val(isNaN(amountValue) ? 0 : amountValue);';
	print '	});';
	print '});';
	print '</script>';
}


$NBMAX = getDolGlobalInt('MAIN_SIZE_SHORTLIST_LIMIT');
$max = getDolGlobalInt('MAIN_SIZE_SHORTLIST_LIMIT');

print '</div>';

// End of page
llxFooter();
$db->close();
