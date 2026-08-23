<?php

namespace App\Http\Controllers;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\View\View;

class SignageController extends Controller
{
    /**
     * Public, unauthenticated full-screen display of the live public board,
     * intended for a digital-signage rotation. No session or write access —
     * the page only ever polls the existing public /game/state endpoint.
     */
    public function show(): View
    {
        $joinUrl = url('/');

        $qrSvg = (new Builder(
            writer: new SvgWriter,
            data: $joinUrl,
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 240,
            margin: 10,
            foregroundColor: new Color(15, 23, 42),
            backgroundColor: new Color(255, 255, 255),
        ))->build()->getString();

        return view('signage', [
            'joinUrl' => $joinUrl,
            'qrSvg' => $qrSvg,
        ]);
    }
}
