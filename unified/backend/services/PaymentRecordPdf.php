<?php
declare(strict_types=1);
/** Reuse the installed TCPDF engine; no remote HTML/images or new dependency. */
final class PaymentRecordPdf
{
    public static function render(array $view,string $scratch):string
    {
        if(!extension_loaded('curl'))throw new RuntimeException('PAYMENT_PDF_CURL_EXTENSION_REQUIRED');
        $real=realpath($scratch);
        if(!$real||is_link($scratch)||!is_dir($real)||!is_writable($real)
            ||str_contains(strtolower(str_replace('\\','/',$real)),'/htdocs/')
            ||(PHP_OS_FAMILY!=='Windows'&&(fileperms($real)&0077)!==0))throw new RuntimeException('PRIVATE_PDF_SCRATCH_REQUIRED');
        $cache=$real.DIRECTORY_SEPARATOR;
        if(defined('K_PATH_CACHE')&&realpath(K_PATH_CACHE)!==$real)throw new RuntimeException('PRIVATE_PDF_CACHE_MISMATCH');
        if(!defined('K_PATH_CACHE'))define('K_PATH_CACHE',$cache);
        require_once __DIR__.'/../vendor/autoload.php';
        $pdf=new TCPDF('P','mm','A4',true,'UTF-8',false);
        $pdf->setPrintHeader(false);$pdf->setPrintFooter(false);$pdf->SetCreator('OroConnect');$pdf->SetTitle('Payment record');
        $pdf->SetFont('helvetica','',11);$pdf->AddPage();
        $lines=['Payment record','Not an official tax receipt.','Record: '.$view['receipt_number'],
            'Request: '.$view['request_id'],'Amount (PHP): '.number_format($view['amount_centavos']/100,2,'.',''),'State: '.$view['status']];
        if(($view['payment_method']??null)==='Cash'){
            $lines[]='Payment method: Cash (confirmed by authorized staff)';
            $lines[]='Payment location: Barangay Hall';
            $lines[]='Recorded: '.$view['created_at'];
        }
        foreach($view['reversal_history']??[]as $h)$lines[]=$h['kind'].': '.$h['reason_code'].'; '.$h['created_at'];
        $pdf->MultiCell(0,7,implode("\n",$lines));$body=$pdf->Output('payment-record.pdf','S');
        if(!is_string($body)||strlen($body)>1048576||!str_starts_with($body,'%PDF-'))throw new RuntimeException('PAYMENT_PDF_BOUND');
        return $body;
    }
}
