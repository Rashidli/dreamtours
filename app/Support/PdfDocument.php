<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;

/** HTML to a letter-size PDF, with the settings every DreamTour document uses. */
class PdfDocument
{
    public static function fromHtml(string $html): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans'); // covers – · é and other non-ASCII characters
        $options->set('isRemoteEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('letter');
        $pdf->render();

        return $pdf->output();
    }
}
