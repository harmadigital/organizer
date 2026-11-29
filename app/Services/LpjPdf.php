<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;

/**
 * The LPJ as a PDF, from LpjContent (the same content as the Word file).
 */
class LpjPdf
{
    public function __construct(
        private LpjContent $content,
        private DisplayTime $time,
    ) {}

    public function html(User $viewer, Event $event): string
    {
        $content = $this->content->build($viewer, $event);
        $asUri = fn (array $byReport): array => array_map(
            fn (array $photos): array => array_map(fn (string $jpeg): string => 'data:image/jpeg;base64,'.base64_encode($jpeg), $photos),
            $byReport,
        );

        return view('events.pdf.lpj', [
            'closeout' => $content['closeout'],
            'cashbook' => $content['cashbook'],
            'sessionPhotos' => $asUri($content['photos']['sessions']),
            'photos' => $asUri($content['photos']['divisions']),
            'printedAt' => $this->time->format(now()),
        ])->render();
    }

    public function render(User $viewer, Event $event): string
    {
        $options = (new Options)
            ->setIsRemoteEnabled(false)
            ->setIsPhpEnabled(false)
            ->setIsJavascriptEnabled(false)
            ->setDefaultFont('DejaVu Sans')
            ->setChroot([resource_path()]);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($this->html($viewer, $event), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $pdf->getCanvas()->page_text(500, 810, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', 'DejaVu Sans', 8, [0.4, 0.4, 0.4]);

        return (string) $pdf->output();
    }

    /**
     * "lpj-perayaan-natal-2026.pdf"
     */
    public function filename(Event $event): string
    {
        return 'lpj-'.Str::slug($event->name).'.pdf';
    }
}
