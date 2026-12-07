<?php

namespace App\Http\Controllers;

use charlieuki\ReceiptPrinter\ReceiptPrinter as ReceiptPrinter;
use Illuminate\Http\Request;
use App\Vendor;
use App\order;
use App\pdfClass;
use App\receiptpdf;
use App\labelPrinter;
use Crabbly\Fpdf\Fpdf;
use App\Models\Code128;
use Illuminate\Support\Facades\DB;
use PDF;
use App\Customer;
use App\Models\Order as ModelsOrder;

class PrintController extends Controller
{

    public function printBarcode(Request $request)
    {
        return $request->url . "?code=" . $request->code . "&name=" . $request->name . "&price=" . $request->price . "&name_margin1=" . $request->margin1 . "&name_margin2=" . $request->margin2 . "&printheader=" . $request->printheader;
    }
    //
    public function try(Request $request, Vendor $vendor, order $order)
    {
        $data = array();
        $returnHTML = view('Print.receipt')->with('data', $data)->render();

        // PDF::SetTitle('Hello World');
        // set default header data

        PDF::AddPage('P', array(80, 200));
        // PDF::setRTL(true);
        // set font
        // echo asset('/');exit;
        PDF::SetFont('dejavusans', '', 18);
        PDF::writeHTML($returnHTML, true, false, true, false, '');

        PDF::Output('hello_world.pdf');
    }
    public function index(Request $request, Vendor $vendor, order $order, Customer $customer)
    {
        $request->receipt = str_replace("{{1}}", "", $request->receipt);
        $itemQty = 0;
        $tQty = 0;
        // $company = $vendor->company(session('company_id'));
        $general = $order->getReceiptGeneral($request->receipt);
        $company = $vendor->getCompanyByBranch($general[0]->branchId);
        $branch = $vendor->getBranch($general[0]->branchId);
        $details = $order->orderItemsForPrint($general[0]->receiptID);
        // $balance = $order->getCustBalance($general[0]->customerId);
        $balance = $customer->getcustomersForReceipt($general[0]->customerId, $company[0]->company_id, $general[0]->branchId);


        $pdf = new receiptpdf('P', 'mm', array(80, 200));


        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetMargins(1, 0, 0, 1);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->SetTitle($general[0]->receipt_no);

        $pdf->Image(asset('storage/images/company/' . $company[0]->logo), 28, 4, -200);
        $pdf->ln(23);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(80, 0, $company[0]->name, 0, 1, 'C');
        $pdf->SetFont('Arial', '', 7);
        $pdf->Multicell(80, 7, $branch[0]->branch_address, 0, 'C', 0);
        $pdf->Cell(80, 1, $branch[0]->branch_ptcl . " | " . $branch[0]->branch_mobile, 0, 1, 'C');
        //        $pdf->Cell(50,6,"www.sabsons.com.pk",0,1,'C');
        // $pdf->ln(2);
        // $pdf->SetFont('Arial','B',10);
        // $pdf->Cell(80,5,"RECEIPT",0,1,'C');
        // $pdf->Cell(80,4,$general[0]->receipt_no,0,1,'C');
        // $pdf->Cell(80,5,$general[0]->customerName,0,1,'C');

        // NEW WORK
        $pdf->ln(2);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(25, 6, "Receipt No", 'T', 0, 'L');
        $pdf->Cell(5, 6, ":", 'T', 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(50, 6, $general[0]->receipt_no ?? "N/A", 'T', 1, 'L');

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(25, 6, "Customer", 0, 0, 'L');
        $pdf->Cell(5, 6, ":", 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(50, 6, $general[0]->customerName ?? "N/A", 0, 1, 'L');

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(25, 6, "Contact", 0, 0, 'L');
        $pdf->Cell(5, 6, ":", 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(50, 6, $general[0]->mobile ?? "N/A", 0, 1, 'L');

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(25, 6, "Membership", 0, 0, 'L');
        $pdf->Cell(5, 6, ":", 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(50, 6, $general[0]->membership_card_no ?? "N/A", 0, 1, 'L');

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(25, 6, "Delivery Date", 'B', 0, 'L');
        $pdf->Cell(5, 6, ":", 'B', 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(50, 6, date("d-m-Y", strtotime($general[0]->delivery_date)) ?? "N/A", 'B', 1, 'L');

        $pdf->ln(2);
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->SetTextColor(255, 0, 0);
        $pdf->Cell(80, 4, strtoupper($general[0]->payment_mode . " payment"), 0, 1, 'C');
        $pdf->ln(2);
        $pdf->SetTextColor(0, 0, 0);


        //
        //        $pdf->SetFont('Arial','B',10);
        //        $pdf->Cell(20,5,"Customer",0,0,'L');
        //        $pdf->SetFont('Arial','',10);
        //        $pdf->Cell(60,5,$general[0]->customerName,0,1,'L');
        //
        //
        //        $pdf->SetFont('Arial','B',10);
        //        $pdf->Cell(15,5,"Mobile :",0,0,'L');
        //        $pdf->SetFont('Arial','',10);
        //        $pdf->Cell(25,5,$general[0]->mobile,0,0,'L');
        //        $pdf->SetFont('Arial','B',10);
        //        $pdf->Cell(15,5,"Phone :",0,0,'L');
        //        $pdf->SetFont('Arial','',10);
        //        $pdf->Cell(25,5,$general[0]->phone,0,1,'L');
        //
        //
        //        $pdf->SetFont('Arial','B',10);
        //        $pdf->Cell(20,5,"Address :",0,0,'L');
        //        $pdf->SetFont('Arial','',10);
        //        $pdf->Cell(60,5,$general[0]->address,0,1,'L');

        // $pdf->ln(1);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(10, 6, "Date  ", 'T,B', 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(40, 6, date("d-m-Y", strtotime($general[0]->date)), 'T,B', 0, 'L');

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(10, 6, "Time  ", 'T,B', 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(15, 6, date("H:i a", strtotime($general[0]->time)), 'T,B', 1, 'L');

        $pdf->ln(2);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->setFillColor(233, 233, 233);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(43, 7, 'Product', 0, 0, 'L', 1);
        $pdf->Cell(12, 7, 'Price', 0, 0, 'L', 1);
        $pdf->Cell(10, 7, 'Qty', 0, 0, 'C', 1);
        $pdf->Cell(10, 7, 'Price', 0, 1, 'C', 1);

        $pdf->SetFont('Arial', '', 10);
        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);
        foreach ($details as $val) {
            $pdf->SetFont('Arial', '', 10);
            $itemQty++;
            $tQty = $tQty + $val->total_qty;

            $pdf->Cell(43, 5, $val->product_name, 0, 0, 'L', 1);
            $pdf->Cell(12, 5, $val->item_price, 0, 0, 'L', 1);
            $pdf->Cell(10, 5, $val->total_qty, 0, 0, 'C', 1);
            $pdf->Cell(10, 5, number_format($val->total_amount, 0), 0, 1, 'C', 1);

            if ($val->note != "" && $val->note != "Note : None") {
                $pdf->SetFont('Arial', 'BI', 8);
                $pdf->Cell(5, 5, "", 0, 0, 'L', 1);
                $pdf->Cell(70, 5, "Note: " . $val->note, 0, 1, 'L', 1);
                $pdf->ln(1);
            }
        }

        $pdf->ln(3);
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(20, 6, "Item Qty : ", 'T,B', 0, 'L');
        $pdf->Cell(38, 6, $itemQty, 'T,B', 0, 'L');
        $pdf->Cell(17, 6, $tQty, 'T,B', 1, 'L');

        $pdf->ln(3);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(35, 6, "Total Amount", 0, 0, 'L', 1);
        $pdf->Cell(10, 6, ":", 0, 0, 'C', 1);
        $pdf->Cell(30, 6, number_format($general[0]->actual_amount, 0), 0, 1, 'R', 1);



        if ($general[0]->discount_amount > 0) {
            $pdf->Cell(35, 6, "Discount Amount", 0, 0, 'L', 1);
            $pdf->Cell(10, 6, ":", 0, 0, 'C', 1);
            $pdf->Cell(30, 6, number_format($general[0]->discount_amount, 0), 0, 1, 'R', 1);
        }

        if ($general[0]->credit_card_transaction > 0) {
            $pdf->Cell(35, 6, "Card Charges", 0, 0, 'L', 1);
            $pdf->Cell(10, 6, ":", 0, 0, 'C', 1);
            $pdf->Cell(30, 6, number_format($general[0]->actual_amount / 100 * $general[0]->value, 0), 0, 1, 'R', 1);
        }

        if ($general[0]->delivery_charges > 0) {
            $pdf->Cell(35, 6, "Delivery Charges", 0, 0, 'L', 1);
            $pdf->Cell(10, 6, ":", 0, 0, 'C', 1);
            $pdf->Cell(30, 6, number_format($general[0]->charges, 0), 0, 1, 'R', 1);
        }

        if ($general[0]->delivery_charges > 0 || $general[0]->credit_card_transaction > 0 || $general[0]->discount_amount > 0) {
            $pdf->Cell(35, 6, "Gross Amount", 0, 0, 'L', 1);
            $pdf->Cell(10, 6, ":", 0, 0, 'C', 1);
            $pdf->Cell(30, 6, number_format($general[0]->actual_amount - $general[0]->discount_amount + ($general[0]->total_amount / 100 * $general[0]->value)  + $general[0]->charges, 0), 0, 1, 'R', 1);
        }

        if ($general[0]->sales_tax_amount > 0 || $general[0]->srb > 0) {
            $pdf->Cell(35, 6, "Sales Tax (" . ($general[0]->sales_tax_amount > 0 ?  "FBR" : "SRB") . ") ", 0, 0, 'L', 1);
            $pdf->Cell(10, 6, ":", 0, 0, 'C', 1);
            $pdf->Cell(30, 6, number_format(($general[0]->sales_tax_amount > 0 ?  $general[0]->sales_tax_amount : $general[0]->srb), 0), 0, 1, 'R', 1);
        }

        $pdf->Cell(35, 6, "Net Amount", 0, 0, 'L', 1);
        $pdf->Cell(10, 6, ":", 0, 0, 'C', 1);
        $pdf->Cell(30, 6, number_format((float)$general[0]->total_amount, 0), 0, 1, 'R', 1); //- $general[0]->discount_amount  + $general[0]->sales_tax_amount +$general[0]->srb

        if ($general[0]->receive_amount < $general[0]->total_amount) {
            $pdf->Cell(35, 6, "Received Amount", 0, 0, 'L', 1);
            $pdf->Cell(10, 6, ":", 0, 0, 'C', 1);
            $pdf->Cell(30, 6, number_format((float)$general[0]->receive_amount, 0), 0, 1, 'R', 1);

            $pdf->Cell(35, 6, "Receipt Balance", 0, 0, 'L', 1);
            $pdf->Cell(10, 6, ":", 0, 0, 'C', 1);
            $pdf->Cell(30, 6, number_format($general[0]->total_amount, 0), 0, 1, 'R', 1); //((float)$general[0]->total_amount - $general[0]->discount_amount) - (float)$general[0]->receive_amount + $general[0]->sales_tax_amount +$general[0]->srb

            $pdf->Cell(35, 6, "Total Balance", 0, 0, 'L', 1);
            $pdf->Cell(10, 6, ":", 0, 0, 'C', 1);
            $pdf->Cell(30, 6, number_format((!empty($balance) ? $balance[0]->balance : 0), 0), 0, 1, 'R', 1);
        }




        $pdf->ln(3);
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(75, 8, "Timing : 10:30 AM To 6:30 PM", 'T,B', 1, 'C');

        $pdf->ln(2);
        $pdf->Cell(75, 5, "Solution By Sabsons|Sabsoft", 0, 1, 'C');
        $pdf->Cell(75, 5, "www.sabsoft.com.pk | 9221-34389215-16-17", 0, 1, 'C');



        header('Content-Type: application/pdf; charset=utf-8');
        echo $pdf->Output('I', $general[0]->receipt_no . ".pdf", true);
        exit;


        return response($pdf->Output())
            ->header('Content-Type', 'application/pdf');

        //save file
        //        $pdf->Output('Receipt.pdf', 'D');



    }

    public function printVoucher(Request $request, order $order, Vendor $vendor)
    {
        $itemQty = 0;
        $tQty = 0;
        $resolved = \App\Services\ReceiptLookup::find($request->receipt);
        abort_if(!$resolved, 404, 'Receipt not found');
        $general = $order->getReceiptGeneral($resolved->id);
        abort_if(empty($general), 404, 'Receipt not found');
        $company = $vendor->getCompanyByBranch($general[0]->branchId);//$general[0]->branchId
        $branch = $vendor->getBranch($general[0]->branchId);
        $details = $order->orderItemsForPrint($general[0]->receiptID);

        $pdf = new Code128('L', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);

        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetMargins(3, 0, [0, 3]);
        $pdf->SetFont('Arial', 'B', 25);

        $pdf->Cell(90, 0, $pdf->Image(asset('storage/images/company/' . $company[0]->logo), 40, 2, -200), 0, 0, 'C');
        $pdf->Cell(2, 0, "", 0, 0, 'C');
        $pdf->Cell(95, 0, $pdf->Image(asset('storage/images/company/' . $company[0]->logo), 135, 2, -200), 0, 0, 'C');
        $pdf->Cell(2, 0, "", 0, 0, 'C');
        $pdf->Cell(95, 0, $pdf->Image(asset('storage/images/company/' . $company[0]->logo), 226, 2, -200), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 10);
        $pdf->ln(18);

        $pdf->SetFont('Arial', 'B', 15);
        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(95, 7, $company[0]->name, 0, 0, 'C', 1);
        $pdf->Cell(95, 7, $company[0]->name, 0, 0, 'C', 1);
        $pdf->Cell(95, 7, $company[0]->name, 0, 1, 'C', 1);
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(95, 7, $branch[0]->branch_address, 0, 0, 'C', 1);
        $pdf->Cell(95, 7, $branch[0]->branch_address, 0, 0, 'C', 1);
        $pdf->Cell(95, 7, $branch[0]->branch_address, 0, 1, 'C', 1);
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(95, 7, ucwords($general[0]->customerName), 0, 0, 'C', 1);
        $pdf->Cell(95, 7, ucwords($general[0]->customerName), 0, 0, 'C', 1);
        $pdf->Cell(95, 7, ucwords($general[0]->customerName), 0, 1, 'C', 1);
        $pdf->SetTextColor(255, 0, 0);
        $pdf->Cell(95, 7, strtoupper($general[0]->payment_mode . " payment"), 0, 0, 'C', 1);
        $pdf->Cell(95, 7, strtoupper($general[0]->payment_mode . " payment"), 0, 0, 'C', 1);
        $pdf->Cell(95, 7, strtoupper($general[0]->payment_mode . " payment"), 0, 1, 'C', 1);

        $pdf->SetTextColor(0, 0, 0);

        $pdf->SetFont('Arial', 'B', 15);
        $pdf->setFillColor(0, 0, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(95, 7, 'OFFICE COPY', 'B', 0, 'C', 1);
        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(2, 7, '', 0, 0, 'C', 1);
        $pdf->setFillColor(0, 0, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(95, 7, 'CUSTOMER COPY', 'B', 0, 'C', 1);
        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(2, 7, '', 0, 0, 'C', 0);
        $pdf->setFillColor(0, 0, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(95, 7, 'WORKSHOP COPY', 'B', 1, 'C', 1);

        $pdf->ln(3);
        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(22, 8, 'Receipt No.', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(32.5, 8, $general[0]->receipt_no, 0, 0, 'L');
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(15, 8, 'Date', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(25.5, 8, date("d-m-Y", strtotime($general[0]->date)), 0, 0, 'L');
        $pdf->Cell(2, 8, "", 0, 0, 'L');
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(22, 8, 'Receipt No.', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(32.5, 8, $general[0]->receipt_no, 0, 0, 'L');
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(15, 8, 'Date', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(25.5, 8, date("d-m-Y", strtotime($general[0]->date)), 0, 0, 'L');
        $pdf->Cell(2, 8, "", 0, 0, 'L');

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(22, 8, 'Receipt No.', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(32.5, 8, $general[0]->receipt_no, 0, 0, 'L');
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(15, 8, 'Date', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(25.5, 8, date("d-m-Y", strtotime($general[0]->date)), 0, 1, 'L');

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(22, 8, 'Order #', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(32.5, 8, $general[0]->receiptID, 0, 0, 'L');
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(15, 8, 'Time', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(25.5, 8, date("H:i a", strtotime($general[0]->time)), 0, 0, 'L');
        $pdf->Cell(2, 8, "", 0, 0, 'L');

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(22, 8, 'Order #', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(32.5, 8, $general[0]->receiptID, 0, 0, 'L');
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(15, 8, 'Time', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(25.5, 8, date("H:i a", strtotime($general[0]->time)), 0, 0, 'L');
        $pdf->Cell(2, 8, "", 0, 0, 'L');

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(22, 8, 'Order #', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(32.5, 8, $general[0]->receiptID, 0, 0, 'L');
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(15, 8, 'Time', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(25.5, 8, date("H:i a", strtotime($general[0]->time)), 0, 1, 'L');

        // PRINT DATE & TIME
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(37.5, 8, 'Print DateTime ', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(57.5, 8, date("d M Y h:i a"), 0, 0, 'L');
        $pdf->Cell(2, 8, "", 0, 0, 'L'); // GAP

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(37.5, 8, 'Print DateTime ', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(57.5, 8, date("d M Y h:i a"), 0, 0, 'L');
        $pdf->Cell(2, 8, "", 0, 0, 'L'); // GAP

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(37.5, 8, 'Print DateTime ', 0, 0, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(57.5, 8, date("d M Y h:i a"), 0, 1, 'L');
        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(15, 8, '', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(26, 8, date("h:i a"), 0, 0, 'L');

        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(22, 8, 'Print Date ', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(32.5, 8, date("d M y"), 0, 0, 'L');
        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(15, 8, 'Print Time', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(26, 8, date("h:i a"), 0, 0, 'L');

        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(22, 8, 'Print Date ', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(32.5, 8, date("d M y"), 0, 0, 'L');
        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(15, 8, 'Print Time', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(26, 8, date("h:i a"), 0, 1, 'L');

        $pdf->ln(2);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->setFillColor(233, 233, 233);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(53, 7, 'Product', 0, 0, 'L', 1);
        $pdf->Cell(15, 7, 'Price', 0, 0, 'L', 1);
        $pdf->Cell(13, 7, 'Qty', 0, 0, 'C', 1);
        $pdf->Cell(14, 7, 'Price', 0, 0, 'C', 1);
        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);

        $pdf->Cell(2, 7, '', 0, 0, 'C', 1);

        $pdf->setFillColor(233, 233, 233);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(53, 7, 'Product', 0, 0, 'L', 1);
        $pdf->Cell(15, 7, 'Price', 0, 0, 'L', 1);
        $pdf->Cell(13, 7, 'Qty', 0, 0, 'C', 1);
        $pdf->Cell(14, 7, 'Price', 0, 0, 'C', 1);
        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);

        $pdf->Cell(2, 7, '', 0, 0, 'C', 1);

        $pdf->setFillColor(233, 233, 233);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(53, 7, 'Product', 0, 0, 'L', 1);
        $pdf->Cell(15, 7, 'Price', 0, 0, 'L', 1);
        $pdf->Cell(13, 7, 'Qty', 0, 0, 'C', 1);
        $pdf->Cell(14, 7, 'Price', 0, 1, 'C', 1);


        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->ln(1);
        foreach ($details as $val) {
            $pdf->SetFont('Arial', '', 10);
            $itemQty++;
            $tQty = $tQty + $val->total_qty;

            $pdf->Cell(53, 6, $val->product_name, 0, 0, 'L', 1);
            $pdf->Cell(15, 6, $val->item_price, 0, 0, 'L', 1);
            $pdf->Cell(13, 6, $val->total_qty, 0, 0, 'C', 1);
            $pdf->Cell(14, 6, number_format($val->total_amount, 0), 0, 0, 'C', 1);
            $pdf->Cell(2, 7, '', 0, 0, 'C', 1);
            $pdf->Cell(53, 6, $val->product_name, 0, 0, 'L', 1);
            $pdf->Cell(15, 6, $val->item_price, 0, 0, 'L', 1);
            $pdf->Cell(13, 6, $val->total_qty, 0, 0, 'C', 1);
            $pdf->Cell(14, 6, number_format($val->total_amount, 0), 0, 0, 'C', 1);
            $pdf->Cell(2, 7, '', 0, 0, 'C', 1);
            $pdf->Cell(53, 6, $val->product_name, 0, 0, 'L', 1);
            $pdf->Cell(15, 6, $val->item_price, 0, 0, 'L', 1);
            $pdf->Cell(13, 6, $val->total_qty, 0, 0, 'C', 1);
            $pdf->Cell(14, 6, number_format($val->total_amount, 0), 0, 1, 'C', 1);

            $pdf->ln(3);
            $pdf->SetFont('Arial', 'I', 8);

            $notes = str_split($val->note, 65);
            // echo count($notes);
            // exit();
            $finalIndex = count($notes) - 1;
            for ($i = 0; $i < count($notes); $i++) {
                // echo $i."</br>";
                // $pdf->Cell(5,5,"",0,0,'L',1);
                $pdf->Cell(90, 5, ($i == 0 ? "Note: " : "") . $notes[$i], 0, 0, 'L', 1); //.substr($notes[$i],0,59)

                $pdf->Cell(2, 7, '', 0, 0, 'C', 1);
                $pdf->Cell(5, 5, "", 0, 0, 'L', 1);
                $pdf->Cell(90, 5, ($i == 0 ? "Note: " : "") . $notes[$i], 0, 0, 'L', 1);

                $pdf->Cell(2, 7, '', 0, 0, 'C', 1);
                $pdf->Cell(5, 5, "", 0, 0, 'L', 1);
                if ($i == $finalIndex) {
                    $pdf->Cell(90, 5, ($i == 0 ? "Note: " : "") . $notes[$i], 0, 1, 'L', 1);
                } else {
                    $pdf->Cell(90, 5, ($i == 0 ? "Note: " : "") . $notes[$i], 0, 1, 'L', 1);
                }
            }

            // if($val->note != "" && $val->note != "Note : None"){

            // $pdf->Cell(5,5,"",0,0,'L',1);
            // $pdf->Cell(90,5,"Note1: ".substr($val->note,0,59),0,0,'L',1);

            // }
            // $pdf->Cell(2,7,'',0,0,'C',1);

            // if($val->note != "" && $val->note != "Note : None"){
            // $pdf->Cell(5,5,"",0,0,'L',1);
            // $pdf->Cell(90,5,"Note2: Hello 2",0,0,'L',1);
            // }
            // $pdf->Cell(2,7,'',0,0,'C',1);

            // if($val->note != "" && $val->note != "Note : None"){
            // $pdf->Cell(5,5,"",0,0,'L',1);
            // $pdf->Cell(90,5,"Note3: Hello 3",0,1,'L',1);
            // }
        }

        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(35, 8, 'Customer Name', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(60, 8, ucwords($general[0]->customerName), 0, 0, 'L');
        // $pdf->Cell(2, 8, "", 0, 0, 'L');
        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(35, 8, 'Customer Name', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(60, 8, ucwords($general[0]->customerName), 0, 0, 'L');
        // $pdf->Cell(2, 8, "", 0, 0, 'L');
        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(35, 8, 'Customer Name', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(60, 8, ucwords($general[0]->customerName), 0, 1, 'L');

        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(25, 8, 'Father Name', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(70, 8, 'Noor Muhammad Khan', 0, 0, 'L');
        // $pdf->Cell(2, 8, "", 0, 0, 'L');
        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(25, 8, 'Father Name', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(70, 8, 'Noor Muhammad Khan', 0, 0, 'L');
        // $pdf->Cell(2, 8, "", 0, 0, 'L');
        // $pdf->SetFont('Arial', 'B', 10);
        // $pdf->Cell(25, 8, 'Father Name', 0, 0, 'L');
        // $pdf->SetFont('Arial', '', 10);
        // $pdf->Cell(70, 8, 'Noor Muhammad Khan', 0, 1, 'L');





        // $pdf->ln(3);
        // $pdf->SetFont('Arial', 'B', 12);
        // $pdf->setFillColor(0, 0, 0);
        // $pdf->SetTextColor(255, 255, 255);
        // $pdf->Cell(35, 8, 'Fee Month', 1, 0, 'C', 1);
        // $pdf->Cell(60, 8, 'May - 2023', 1, 0, 'C', 1);
        // $pdf->Cell(2, 8, "", 0, 0, 'L');
        // $pdf->Cell(35, 8, 'Fee Month', 1, 0, 'C', 1);
        // $pdf->Cell(60, 8, 'May - 2023', 1, 0, 'C', 1);
        // $pdf->Cell(2, 8, "", 0, 0, 'L');
        // $pdf->Cell(35, 8, 'Fee Month', 1, 0, 'C', 1);
        // $pdf->Cell(60, 8, 'May - 2023', 1, 1, 'C', 1);

        $pdf->SetFont('Arial', 'B', 12);
        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);

        $pdf->SetFont('Arial', '', 11);
        // foreach ($feesTypes as $key => $feeType) {
        // $pdf->Cell(35, 8, "Monthly ", 1, 0, 'C', 1);
        // $pdf->Cell(60, 8, '500.00', 1, 0, 'C', 1);
        // $pdf->Cell(2, 8, "", 0, 0, 'L');
        // $pdf->Cell(35, 8, "Monthly ", 1, 0, 'C', 1);
        // $pdf->Cell(60, 8, '500.00', 1, 0, 'C', 1);
        // $pdf->Cell(2, 8, "", 0, 0, 'L');
        // $pdf->Cell(35, 8, "Monthly ", 1, 0, 'C', 1);
        // $pdf->Cell(60, 8, '500.00', 1, 1, 'C', 1);
        // }

        $pdf->SetFont('Arial', 'B', 12);
        // $pdf->Cell(35, 8, 'Total', 1, 0, 'C', 1);
        // $pdf->Cell(60, 8, '2500.00', 1, 0, 'C', 1);
        // $pdf->Cell(2, 8, "", 0, 0, 'L');
        // $pdf->Cell(35, 8, 'Total', 1, 0, 'C', 1);
        // $pdf->Cell(60, 8, '2500.00', 1, 0, 'C', 1);
        // $pdf->Cell(2, 8, "", 0, 0, 'L');
        // $pdf->Cell(35, 8, 'Total', 1, 0, 'C', 1);
        // $pdf->Cell(60, 8, '2500.00', 1, 1, 'C', 1);

        // $pdf->Ln(3);
        $pdf->SetFont('Arial', 'B', 15);
        $pdf->setFillColor(0, 0, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(95, 7, 'SIGNATURE', 'B', 0, 'C', 1);
        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(2, 7, '', 0, 0, 'C', 1);
        $pdf->setFillColor(0, 0, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(95, 7, 'SIGNATURE', 'B', 0, 'C', 1);
        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(2, 7, '', 0, 0, 'C', 0);
        $pdf->setFillColor(0, 0, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(95, 7, 'SIGNATURE', 'B', 1, 'C', 1);


        $pdf->setFillColor(255, 255, 255);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Arial', '', 8);
        $pdf->Ln(3);

        // $pdf =new Code128();
        // $pdf->Cell(95, 4, $pdf->Code128(50,150,"1234",30,20), 0, 1, 'L');
        // $pdf->Code128(100,150,"1234",80,20);

        // $pdf->Cell(95, 4, '1. Only cash payment will be accepted in the bank', 0, 0, 'L');
        // $pdf->Cell(2, 4, '', 0, 0, 'C', 1);
        // $pdf->Cell(95, 4, '1. Only cash payment will be accepted in the bank', 0, 0, 'L');
        // $pdf->Cell(2, 4, '', 0, 0, 'C', 1);
        // $pdf->Cell(95, 4, '1. Only cash payment will be accepted in the bank', 0, 1, 'L');

        // $pdf->Cell(95, 4, '2. Ensuring the timely receipt of fee voucher is the responsibility of parents.', 0, 0, 'L');
        // $pdf->Cell(2, 4, '', 0, 0, 'C', 1);
        // $pdf->Cell(95, 4, '2 Ensuring the timely receipt of fee voucher is the responsibility of parents', 0, 0, 'L');
        // $pdf->Cell(2, 4, '', 0, 0, 'C', 1);
        // $pdf->Cell(95, 4, '2. Ensuring the timely receipt of fee voucher is the responsibility of parents', 0, 1, 'L');

        // $pdf->Cell(95, 4, '3. Parents must retain their copy of the paid fee vouchers', 0, 0, 'L');
        // $pdf->Cell(2, 4, '', 0, 0, 'C', 1);
        // $pdf->Cell(95, 4, '3. Parents must retain their copy of the paid fee vouchers', 0, 0, 'L');
        // $pdf->Cell(2, 4, '', 0, 0, 'C', 1);
        // $pdf->Cell(95, 4, '3. Parents must retain their copy of the paid fee vouchers', 0, 1, 'L');

        // $pdf->Cell(95, 4, '4. Fee once paid is not transferable and non-refundable ', 0, 0, 'L');
        // $pdf->Cell(2, 4, '', 0, 0, 'C', 1);
        // $pdf->Cell(95, 4, '4. Fee once paid is not transferable and non-refundable ', 0, 0, 'L');
        // $pdf->Cell(2, 4, '', 0, 0, 'C', 1);
        // $pdf->Cell(95, 4, '4. Fee once paid is not transferable and non-refundable ', 0, 1, 'L');



        // $pdf->Cell(35, 0, $pdf->Image("http://localhost/php/index.php?code=12345", 30, 178, 35, 35, "png"), 0, 0, 'C', 1);
        // $pdf->Cell(35, 0, $pdf->Image("http://localhost/php/index.php?code=12345", 125, 178, 35, 35, "png"), 0, 0, 'C', 1);
        // $pdf->Cell(35, 0, $pdf->Image("http://localhost/php/index.php?code=12345", 223, 178, 35, 35, "png"), 0, 1, 'C', 1);



        return response($pdf->Output())
            ->header('Content-Type', 'application/pdf');
    }

    public function labelPrintingtwentyfivefivty(Request $request, Vendor $vendor, order $order)
    {
        $company = $vendor->company(session('company_id'));

        $pdf = new labelPrinter(); //'L','mm',array(38,28)
        $pdf->AliasNbPages();
        $pdf->AddPage('L', array(25, 50));

        $pdf->SetXY(5, 5);

        if ($request->printheader == "branch") {
            $pdf->SetFont('Arial', 'B', 9);
            $branch = DB::table("branch")->where("branch_id", session("branch"))->get("branch_name");
            // $pdf->Cell(0, 6, strtoupper($branch[0]->branch_name), 0, 1, "C");
            $pdf->text(10, 5, strtoupper($branch[0]->branch_name));
        } else {
            $pdf->SetFont('Arial', 'B', 9);
            // $pdf->Cell(45, -3, strtoupper($company[0]->name), 0, 1, "C");
            $pdf->text(20, 5, strtoupper($company[0]->name));
        }

        $pdf->SetXY(5, 5);
        $pdf->text(2, 9, strtoupper($request->name));
        // // $pdf->SetFont('Arial', '', 7);
        // $pdf->Cell(0, -5, strtoupper($request->name), 0, 1, "C");

        $code = 'ABCDEFG123456';
        $pdf->Code128(2, 10, $request->code, 46, 8);

        $labelWidth = 50; // width of the label in mm
        $textWidth = $pdf->GetStringWidth($request->code);
        $x = ($labelWidth - $textWidth) / 2;
        $pdf->text($x, 21, $request->code);
        $pdf->SetXY(5, 5);
        $pdf->text(13, 24, "PRICE : " . number_format($request->price) . " RS");

        return response($pdf->Output())
            ->header('Content-Type', 'application/pdf');
    }


    public function labelPrintingsixtyforty(Request $request, Vendor $vendor, order $order)
    {

        $company = $vendor->company(session('company_id'));

        $pdf = new labelPrinter(); //'L','mm',array(38,28)
        $pdf->AliasNbPages();
        $pdf->AddPage('L', array(60, 40));
        //        $pdf->SetMargins(0,0,0,0);

        $pdf->SetFont('Arial', 'B', 11);
        if ($request->printheader == "branch") {
            $branch = DB::table("branch")->where("branch_id", session("branch"))->get("branch_name");
            $pdf->cell(40, -9, strtoupper($branch[0]->branch_name), 0, 1, "C");
        } else {
            $pdf->cell(40, -9, strtoupper($company[0]->name), 0, 1, "C");
        }
        $pdf->cell(40, 18, strtoupper($request->name), 0, 1, "C");
        //         $pdf->text(12,12,strtoupper($company[0]->name));

        //A set
        $code = 'ABCDEFG123456';
        $pdf->Code128(7, 13, $request->code, 45, 12);

        //        $pdf->cell(60,10,number_format($request->price,0));
        $labelWidth = 60; // width of the label in mm
        $textWidth = $pdf->GetStringWidth($request->code);
        $x = ($labelWidth - $textWidth) / 2;
        $pdf->text($x, 30, $request->code);
        $pdf->SetXY(5, 5);
        $pdf->text(15, 36, "PRICE : " . number_format($request->price) . " RS");



        //save file
        return response($pdf->Output())
            ->header('Content-Type', 'application/pdf');
    }

    //SINGLE PATTERN 19 h x 28 w
    public function labelPrinting1928(Request $request, Vendor $vendor, order $order)
    {
        $name_margin = $request->name_margin;
        $company = $vendor->company(session('company_id'));

        $pdf = new labelPrinter();
        $pdf->AliasNbPages();
        $pdf->AddPage('L', array(28, 19));
        //        $pdf->SetMargins(0,0,0,0);

        $pdf->SetFont('Arial', 'B', 6);
        if ($request->printheader == "branch") {
            $branch = DB::table("branch")->where("branch_id", session("branch"))->get("branch_name");
            $pdf->cell(8, -15, strtoupper($branch[0]->branch_name), 0, 1, "C");
        } else {
            $pdf->cell(8, -15, strtoupper($company[0]->name), 0, 1, "C");
        }
        $pdf->cell(8, -10, strtoupper($request->name), 0, 1, "C");
        $pdf->text($name_margin, 6, strtoupper($request->name));

        //A set
        $code = 'ABCDEFG123456';
        $pdf->Code128(1, 7, $request->code, 27, 5);
        $labelWidth = 28; // width of the label in mm
        $textWidth = $pdf->GetStringWidth($request->code);
        $x = ($labelWidth - $textWidth) / 2;
        $pdf->text($x, 14, $request->code); // Adjust Y as needed

        $pdf->SetXY(5, 5);
        $pdf->text(7, 17, "PRICE : " . number_format($request->price) . " Rs");


        //save file
        return response($pdf->Output())
            ->header('Content-Type', 'application/pdf');
    }

    //DOUBLE PATTERN 19 h x 28 w
    public function labeldoublePrinting1928(Request $request, Vendor $vendor, order $order)
    {
        $name_margin = $request->name_margin;
        $company = $vendor->company(session('company_id'));

        $pdf = new labelPrinter();
        $pdf->AliasNbPages();
        $pdf->AddPage('L', array(63, 20));
        //        $pdf->SetMargins(0,0,0,0);

        $pdf->SetFont('Arial', 'B', 6);
        if ($request->printheader == "branch") {
            $branch = DB::table("branch")->where("branch_id", session("branch"))->get("branch_name");
            $pdf->cell(8, -15, strtoupper($branch[0]->branch_name), 0, 0, "C");
            $pdf->cell(55, -15, strtoupper($branch[0]->branch_name), 0, 1, "C");
        } else {
            $pdf->cell(8, -15, strtoupper($company[0]->name), 0, 0, "C");
            $pdf->cell(55, -15, strtoupper($company[0]->name), 0, 1, "C");
        }

        $pdf->cell(8, -10, strtoupper($request->name), 0, 1, "C");
        $pdf->text(2, 6, strtoupper($request->name));
        $pdf->text(33, 6, strtoupper($request->name));

        //A set
        $code = 'ABCDEFG123456';
        // $pdf->Code128(1,7,$request->code,27,5);$pdf->Code128(32.5,7,$request->code,27,5);
        // Show Code Here
        $pdf->Code128(1, 7, $request->code, 27, 5);
        $pdf->Code128(32.5, 7, $request->code, 27, 5);
        // Show Code Here
        $textWidth = $pdf->GetStringWidth($request->code);
        $x1 = 1 + (27 - $textWidth) / 2;
        $x2 = 32.5 + (27 - $textWidth) / 2;
        $y = 14; // Adjust Y as needed
        $pdf->text($x1, $y, $request->code);
        $pdf->text($x2, $y, $request->code);
        $pdf->SetXY(5, 5);
        $pdf->text(7, 16, "PRICE : " . number_format($request->price) . " Rs");
        $pdf->text(38, 16, "PRICE : " . number_format($request->price) . " Rs");


        //save file
        return response($pdf->Output())
            ->header('Content-Type', 'application/pdf');
    }

    //TRIPPLE PATTERN 19 h x 28 w
    public function labeltripplePrinting1928(Request $request, Vendor $vendor, order $order)
    {
        $name_margin1 = $request->name_margin1;
        $name_margin2 = $request->name_margin2;
        $name_margin3 = $request->name_margin3;

        $company = $vendor->company(session('company_id'));

        $pdf = new labelPrinter();
        $pdf->AliasNbPages();
        $pdf->AddPage('L', array(90, 19));
        //        $pdf->SetMargins(0,0,0,0);

        $pdf->SetFont('Arial', 'B', 6); //8,55,8

        if ($request->printheader == "branch") {
            $branch = DB::table("branch")->where("branch_id", session("branch"))->get("branch_name");
            $pdf->cell(3, -15, strtoupper($branch[0]->branch_name), 0, 0, "C");
            $pdf->cell(33.5, -15, strtoupper($branch[0]->branch_name), 0, 0, "C");
            $pdf->cell(63.5, -15, strtoupper($branch[0]->branch_name), 0, 1, "C");
        } else {
            $pdf->cell(3, -15, strtoupper($company[0]->name), 0, 0, "C");
            $pdf->cell(33.5, -15, strtoupper($company[0]->name), 0, 0, "C");
            $pdf->cell(63.5, -15, strtoupper($company[0]->name), 0, 1, "C");
        }

        $pdf->text($name_margin1, 5, strtoupper($request->name));
        $pdf->text($name_margin2, 5, strtoupper($request->name));
        $pdf->text($name_margin3, 5, strtoupper($request->name)); //2,33.5,63

        //A set
        $code = 'ABCDEFG123456';
        $pdf->Code128(3, 6, $request->code, 24, 7);
        $pdf->Code128(33.5, 6, $request->code, 24, 7);
        $pdf->Code128(63.5, 6, $request->code, 24, 7);
        // HERE
        $textWidth = $pdf->GetStringWidth($request->code);
        $x1 = 3 + (24 - $textWidth) / 2;
        $x2 = 33.5 + (24 - $textWidth) / 2;
        $x3 = 63.5 + (24 - $textWidth) / 2;
        $y = 16; // Adjust Y as needed
        $pdf->text($x1, $y, $request->code);
        $pdf->text($x2, $y, $request->code);
        $pdf->text($x3, $y, $request->code);
        // HERE
        $pdf->SetXY(5, 5);
        $pdf->text(7, 18, "PRICE : " . number_format($request->price) . " ");
        $pdf->text(38.5, 18, "PRICE : " . number_format($request->price) . " ");
        $pdf->text(69.5, 18, "PRICE : " . number_format($request->price) . " ");


        //save file
        return response($pdf->Output())
            ->header('Content-Type', 'application/pdf');
    }

    //DOUBLE PATTERN 20 h x 38 w
    public function labelPrinting3828(Request $request, Vendor $vendor, order $order)
    {
        $name_margin = $request->name_margin;
        $company = $vendor->company(session('company_id'));

        $pdf = new labelPrinter();
        $pdf->AliasNbPages();
        $pdf->AddPage('L', array(38, 28));
        //        $pdf->SetMargins(0,0,0,0);

        $pdf->SetFont('Arial', 'B', 10);
        if ($request->printheader == "branch") {
            $branch = DB::table("branch")->where("branch_id", session("branch"))->get("branch_name");
            $pdf->cell(20, -14, strtoupper($branch[0]->branch_name), 0, 1, "C");
        } else {
            $pdf->cell(20, -14, strtoupper($company[0]->name), 0, 1, "C");
        }

        $pdf->cell(20, -10, strtoupper("Classic Flavor"), 0, 1, "C");
        $pdf->text($name_margin, 8, strtoupper($request->name));

        //A set
        $code = 'ABCDEFG123456';
        $pdf->Code128(1, 10, $code, 35, 8);
        $labelWidth = 38; // width of the label in mm
        $textWidth = $pdf->GetStringWidth($request->code);
        $x = ($labelWidth - $textWidth) / 2;
        $pdf->text($x, 21, $request->code);
        $pdf->SetXY(5, 5);
        $pdf->text(4, 26, "PRICE : " . number_format($request->price) . " Rs");


        //save file
        return response($pdf->Output())
            ->header('Content-Type', 'application/pdf');
    }

    //SINGLE PATTERN 20 h x 40 w
    public function labelPrinting4020(Request $request, Vendor $vendor, order $order)
    {
        $name_margin = $request->name_margin;
        $company = $vendor->company(session('company_id'));

        $pdf = new labelPrinter();
        $pdf->AliasNbPages();
        $pdf->AddPage('L', array(40, 20));
        //        $pdf->SetMargins(0,0,0,0);

        $pdf->SetFont('Arial', 'B', 9);
        if ($request->printheader == "branch") {
            $branch = DB::table("branch")->where("branch_id", session("branch"))->get("branch_name");
            $pdf->cell(20, -13, strtoupper($branch[0]->branch_name), 0, 1, "C");
        } else {
            $pdf->cell(20, -13, strtoupper($company[0]->name), 0, 1, "C");
        }

        // $pdf->cell(16,-10,strtoupper("Classic Flavor"),0,1,"C");
        $pdf->text($name_margin, 7, strtoupper($request->name));

        //A set
        $code = 'ABCDEFG123456';
        $pdf->Code128(1, 8, $code, 38, 5);
        $labelWidth = 40; // width of the label in mm
        $textWidth = $pdf->GetStringWidth($request->code);
        $x = ($labelWidth - $textWidth) / 2;
        $pdf->text($x, 16, $request->code);
        // $pdf->SetXY(5,5);
        $pdf->text(8, 19, "PRICE : " . number_format($request->price) . " Rs");


        //save file
        return response($pdf->Output())
            ->header('Content-Type', 'application/pdf');
    }

    //DOUBLE PATTERN 20 h x 40 w
    public function labelPrintingdouble4020(Request $request, Vendor $vendor, order $order)
    {
        $name_margin1 = ($request->name_margin1 == 0 ? 1 : $request->name_margin1);
        $name_margin2 = ($request->name_margin2 == 0 ? 47 : $request->name_margin2);
        $company = $vendor->company(session('company_id'));

        $pdf = new labelPrinter();
        $pdf->AliasNbPages();
        $pdf->AddPage('L', array(86, 23));
        //        $pdf->SetMargins(0,0,0,0);

        $pdf->SetFont('Arial', 'B', 9);
        if ($request->printheader == "branch") {
            $branch = DB::table("branch")->where("branch_id", session("branch"))->get("branch_name");
            $pdf->cell(20, -13, strtoupper($branch[0]->branch_name), 0, 0, "C");
            $pdf->cell(71, -13, strtoupper($branch[0]->branch_name), 0, 1, "C");
        } else {
            $pdf->cell(20, -15, strtoupper($company[0]->name), 0, 0, "C");
            $pdf->cell(71, -15, strtoupper($company[0]->name), 0, 1, "C");
        }
        // $pdf->cell(16,-10,strtoupper("Classic Flavor"),0,0,"C");$pdf->cell(16,-10,strtoupper("Classic Flavor"),0,1,"C");
        $pdf->text($name_margin1, 6, strtoupper($request->name));
        $pdf->text($name_margin2, 6, strtoupper($request->name));

        //A set
        $code = 'ABCDEFG123456';
        $pdf->Code128(1, 7, $request->code, 38, 8);
        $pdf->Code128(47, 7, $request->code, 38, 8);
        $textWidth = $pdf->GetStringWidth($request->code);
        $x1 = 1 + (38 - $textWidth) / 2;
        $x2 = 47 + (38 - $textWidth) / 2;
        $y = 18; // Adjust Y as needed to be just below the barcode

        $pdf->text($x1, $y, $request->code);
        $pdf->text($x2, $y, $request->code);
        $pdf->SetXY(5, 5);
        $pdf->text(7, 22, "PRICE : " . number_format($request->price) . " Rs");
        $pdf->text(55, 22, "PRICE : " . number_format($request->price) . " Rs");


        //save file
        return response($pdf->Output())
            ->header('Content-Type', 'application/pdf');
    }


    public function indexMpdf(Request $request, Vendor $vendor, order $order, Customer $customer)
    {
        $orderId = \App\Services\ReceiptLookup::find($request->receipt);
        abort_if(!$orderId, 404, 'Receipt not found');
        $itemQty = 0;
        $tQty = 0;
        $general = $order->getReceiptGeneral($orderId->id);
        abort_if(empty($general), 404, 'Receipt not found');
        $company = $vendor->getCompanyByBranch($general[0]->branchId);
        $branch = $vendor->getBranch($general[0]->branchId);
        $details = $order->orderItemsForPrint($general[0]->receiptID);
        $balance = $customer->getcustomersForReceipt($general[0]->customerId, $company[0]->company_id, $general[0]->branchId);
        $departments = DB::table("sales_receipt_details as srd")
            ->join("inventory_general as ig", "ig.id", "=", "srd.item_code")
            ->join("inventory_department as inv_dept", "inv_dept.department_id", "=", "ig.department_id")
            ->where("srd.receipt_id", $general[0]->receiptID)
            ->distinct()
            ->pluck("inv_dept.department_name")
            ->implode(", ");

        // Configure MPDF
        $defaultConfig = (new \Mpdf\Config\ConfigVariables())->getDefaults();
        $fontDirs = $defaultConfig['fontDir'];

        $defaultFontConfig = (new \Mpdf\Config\FontVariables())->getDefaults();
        $fontData = $defaultFontConfig['fontdata'];

        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => [80, 200],
            'margin_top' => 0,
            'margin_bottom' => 0,
            'margin_left' => 1,
            'margin_right' => 1,
            'fontDir' => array_merge($fontDirs, [
                resource_path('fonts'),
            ]),
            'fontdata' => $fontData,
            'default_font' => 'Arial',
            'directionality' => 'ltr',
            'autoLangToFont' => true,
            'autoScriptToLang' => true,
        ]);

        // Build HTML content
        $html = '
        <style>
            body { font-family: Arial; font-size: 10px;margin: 5px; }
            .header { text-align: center; }
            .logo { text-align: center; margin-bottom: 5px; }
            .company-name { font-weight: bold; font-size: 14px; text-align: center; }
            .company-address { font-size: 8px; text-align: center; }
            .company-contact { font-size: 8px; text-align: center; }
            .receipt-info { margin-top: 5px;padding: 2px;  }
            .receipt-row { margin-bottom: 2px;font-size: 12px;padding: 4px; }
            .label { font-weight: bold; }
            .items-table { width: 100%; border-collapse: collapse; margin-top: 5px; }
            .items-table th { background-color: #e9e9e9; padding: 2px; text-align: left;font-size:12px; }
            .items-table td { padding: 3px;font-size:12px;text-align:center; }
            .total-row { font-weight: bold; }
            .footer { text-align: center; margin-top: 5px; font-size: 8px; }
        </style>
        <div class="header">
            <div class="logo">
                <img src="' . asset('storage/images/company/' . $company[0]->logo) . '" style="max-width: 80px;">
            </div>
            <div class="company-name">' . $company[0]->name . '</div>
            <div class="company-name">' . $branch[0]->branch_name . '</div>
            <div class="company-name">' . $general[0]->terminal_name . '</div>
            <div class="company-address">' . $branch[0]->branch_address . '</div>
            <div class="company-contact">' . $branch[0]->branch_ptcl . ' | ' . $branch[0]->branch_mobile . '</div>
        </div>

        <table style="width:100%; border-collapse:collapse; margin-bottom:10px;border-top: 1px solid #000;margin-top: 5px;">
            <tbody>
                <tr>
                    <td style="padding:4px; font-weight:bold;">Receipt No</td>
                    <td style="padding:4px; text-align:right;">' . ($general[0]->receipt_no ?? "N/A") . '</td>
                </tr>' .
            ($general[0]->web ? '<tr>
                    <td style="padding:4px; font-weight:bold;">Website Order ID</td>
                    <td style="padding:4px; text-align:right;">' . ($general[0]->url_orderid ?? "N/A") . '</td>
                </tr>' : '<tr>
                    <td style="padding:4px; font-weight:bold;">Machine Order No</td>
                    <td style="padding:4px; text-align:right;">' . ($general[0]->machine_terminal_count ?? "N/A") . '</td>
                </tr>') . '
                <tr>
                    <td style="padding:4px; font-weight:bold;">Customer</td>
                    <td style="padding:4px; text-align:right;">' . ($general[0]->customerName ?? "N/A") . '</td>
                </tr>
                <tr>
                    <td style="padding:4px; font-weight:bold;">Contact</td>
                    <td style="padding:4px; text-align:right;">' . ($general[0]->mobile ?? "N/A") . '</td>
                </tr>
                <tr>
                    <td style="padding:4px; font-weight:bold;">Membership</td>
                    <td style="padding:4px; text-align:right;">' . ($general[0]->membership_card_no ?? "N/A") . '</td>
                </tr>
                <tr>
                    <td style="padding:4px; font-weight:bold;">Delivery Date</td>
                    <td style="padding:4px; text-align:right;">' . (!empty($general[0]->delivery_date) ? date("d-m-Y", strtotime($general[0]->delivery_date)) : "N/A") . '</td>
                </tr>
                <tr>
                    <td style="padding:4px; font-weight:bold;">Department</td>
                    <td style="padding:4px; text-align:right;">' . (!empty($departments) ? $departments : "N/A") . '</td>
                </tr>
            </tbody>
        </table>

        <div style="text-align: center; color: red;font-size: 14px; font-weight: bold; margin: 2px 0;border-top: 1px solid #000;border-bottom: 1px solid #000;padding: 2px;">
            ' . strtoupper($general[0]->payment_mode . " payment") . '
        </div>

        <table style="width: 100%; border-collapse: collapse; margin-top: 5px;">
            <tr style="border-top: 1px solid #000; border-bottom: 1px solid #000;">
                <td style="text-align: left; width: 50%;" class="receipt-row">
                     <span class="label" >Date:</span> ' . date("d-m-Y", strtotime($general[0]->date)) . '
                </td>
                <td style="text-align: right; width: 50%;" class="receipt-row">
                    <span class="label" >Time:</span> ' . date("H:i a", strtotime($general[0]->time)) . '
                </td>
            </tr>
        </table>

        <table class="items-table" cellspacing="0" cellpadding="2">
            <thead>
                <tr>
                    <th style="text-align: left;">Product</th>
                    <th style="text-align: center;">Price</th>
                    <th style="text-align: center;">Qty</th>
                    <th style="text-align: center;">Total</th>
                </tr>
            </thead>
            <tbody>';

        if ($general[0]->web) {
            $grouped = $details->groupBy('department_name');
            foreach ($grouped as $deptName => $items) {
                if (!empty($deptName)) {
                    $html .= '
                    <tr></tr>
                    <tr>
                        <td colspan="4" style="text-align: left; font-weight: bold; font-italic: true; background-color: black; color: white; font-size: 10px;text-align: center;" >' . $deptName . '</td>
                    </tr>';
                }
                foreach ($items as $val) {
                    $itemQty++;
                    $tQty += $val->total_qty;
                    $html .= '
                <tr>
                    <td style="text-align: left;">' . $val->product_name . '</td>
                    <td>' . number_format($val->item_price, 0) . '</td>
                    <td>' . $val->total_qty . '</td>
                    <td>' . number_format($val->total_amount, 0) . '</td>
                </tr>';
                    if ($val->note != "" && $val->note != "Note : None") {
                        $html .= '
                <tr>
                    <td colspan="4" style="font-style: italic; font-size: 8px;">Note: ' . $val->note . '</td>
                </tr>';
                    }
                }
            }
        } else {
            foreach ($details as $val) {
                $itemQty++;
                $tQty += $val->total_qty;
                $html .= '
                <tr>
                    <td style="text-align: left;">' . $val->product_name . '</td>
                    <td>' . number_format($val->item_price, 0) . '</td>
                    <td>' . $val->total_qty . '</td>
                    <td>' . number_format($val->total_amount, 0) . '</td>
                </tr>';
                if ($val->note != "" && $val->note != "Note : None") {
                    $html .= '
                <tr>
                    <td colspan="4" style="font-style: italic; font-size: 8px;">Note: ' . $val->note . '</td>
                </tr>';
                }
            }
        }

        $html .= '
                <tr style="background-color: #e9e9e9;border-top: 1px solid #000;border-bottom: 1px solid #000;margin-top: 5px;">
                    <td colspan="2" style="text-align: left;"><span class="label">Item Qty:</span> ' . $itemQty .  '</td>
                    <td>' . $tQty . '</td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <table style="margin-top:5px; width:100%; border-collapse: collapse;">
    <tbody>
        <tr>
            <td style="padding:4px; font-weight:bold;font-size:12px;">Total Amount</td>
            <td style="padding:4px; text-align:right;font-size:12px;">' . number_format($general[0]->actual_amount, 0) . '</td>
        </tr>';

        if ($general[0]->discount_amount > 0) {
            $html .= '
                <tr>
                    <td style="padding:4px; font-weight:bold;font-size:12px;">Discount Amount</td>
                    <td style="padding:4px; text-align:right;font-size:12px;">' . number_format($general[0]->discount_amount, 0) . '</td>
                </tr>';
        }

        if ($general[0]->credit_card_transaction > 0) {
            $html .= '
                <tr>
                    <td style="padding:4px; font-weight:bold;font-size:12px;">Card Charges:</td>
                    <td style="padding:4px; text-align:right;font-size:12px;">' . number_format($general[0]->actual_amount / 100 * $general[0]->value, 0) . '</td>
                </tr>';
        }

        if ($general[0]->delivery_charges > 0) {
            $html .= '
                <tr>
                    <td style="padding:4px; font-weight:bold;font-size:12px;">Delivery Charges:</td>
                    <td style="padding:4px; text-align:right;font-size:12px;">' . number_format($general[0]->charges, 0) . '</td>
                </tr>';
        }

        if ($general[0]->delivery_charges > 0 || $general[0]->credit_card_transaction > 0 || $general[0]->discount_amount > 0) {
            $html .= '
                <tr>
                    <td style="padding:4px; font-weight:bold;font-size:12px;">Gross Amount:</td>
                    <td style="padding:4px; text-align:right;font-size:12px;">' . number_format($general[0]->actual_amount - $general[0]->discount_amount + ($general[0]->total_amount / 100 * $general[0]->value) + $general[0]->charges, 0) . '</td>
                </tr>';
        }

        if ($general[0]->sales_tax_amount > 0 || $general[0]->srb > 0) {
            $html .= '
                <tr>
                    <td style="padding:4px; font-weight:bold;font-size:12px;">Sales Tax (' . ($general[0]->sales_tax_amount > 0 ? "FBR" : "SRB") . '):</td>
                    <td style="padding:4px; text-align:right;font-size:12px;">' . number_format(($general[0]->sales_tax_amount > 0 ? $general[0]->sales_tax_amount : $general[0]->srb), 0) . '</td>
                </tr>';
        }

        $html .= '
                <tr>
                    <td style="padding:4px; font-weight:bold;font-size:12px;">Net Amount:</td>
                    <td style="padding:4px; text-align:right;font-size:12px;">' . number_format((float)$general[0]->total_amount, 0) . '</td>
                </tr>';

        if ($general[0]->receive_amount < $general[0]->total_amount) {
            $html .= '
                <tr>
                    <td style="padding:4px; font-weight:bold;font-size:12px;">Received Amount:</td>
                    <td style="padding:4px; text-align:right;font-size:12px;">' . number_format((float)$general[0]->receive_amount, 0) . '</td>
                </tr>
                <tr>
                    <td style="padding:4px; font-weight:bold;">Receipt Balance:</td>
                    <td style="padding:4px; text-align:right;">' . number_format($general[0]->total_amount, 0) . '</td>
                </tr>';
            if (session('company_id') != 74) {
                $html .= '<tr>
                            <td style="padding:4px; font-weight:bold;font-size:12px;">Total Balance:</td>
                            <td style="padding:4px; text-align:right;font-size:12px;">' . number_format((!empty($balance) ? $balance[0]->balance : 0), 0) . '</td>
                        </tr>';
            }
        }

        $html .= '
            </tbody>
        </table>

        <div class="footer">
            <div>Timing: 10:30 AM To 6:30 PM</div>
            <div>Solution By Sabsons|Sabsoft</div>
            <div>www.sabsoft.com.pk | 9221-34389215-16-17</div>
        </div>';

        // Write HTML to PDF
        $mpdf->WriteHTML($html);

        // Output PDF
        return response($mpdf->Output($general[0]->receipt_no . ".pdf", 'I'))
            ->header('Content-Type', 'application/pdf');
    }
}

//REFERENCE LINK FOR BARCODES : http://www.fpdf.org/en/script/script88.php