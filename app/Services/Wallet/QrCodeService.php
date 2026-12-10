<?php

namespace App\Services\Wallet;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class QrCodeService
{
    public function svg(string $data, int $scale = 6): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => $scale,
            'addQuietzone' => true,
            'svgAddXmlHeader' => false,
            'svgUseFillAttributes' => true,
        ]);

        return (new QRCode($options))->render($data);
    }

    public function dataUri(string $data, int $scale = 6): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode($this->svg($data, $scale));
    }
}
