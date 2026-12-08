<?php

namespace App\Support\HR\Pds;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * A PDS on CS Form No. 212 (Revised 2026), for the print page and as the
 * Excel copy: both from PdsForm, so they show the same entries. IMIS only
 * generates the form; it is signed and sworn to on paper.
 */
class PdsPrintout
{
    public function __construct(private PdsForm $form, private PdsFormWorkbook $workbook) {}

    /**
     * Props for HR/PdsPrint.
     *
     * @param  array{identity: array<string, mixed>, sections: array<string, mixed>}  $pds
     * @return array<string, mixed>
     */
    public function page(array $pds, ?string $photoUrl, string $excelUrl): array
    {
        return [
            'pages' => $this->form->pages($pds),
            'photoUrl' => $photoUrl,
            'excelUrl' => $excelUrl,
        ];
    }

    /**
     * The filled-in workbook as a download.
     *
     * @param  array{identity: array<string, mixed>, sections: array<string, mixed>}  $pds
     * @param  string|null  $photoPath  the photo's path on PdsPhotos::DISK
     */
    public function download(array $pds, ?string $photoPath): Response
    {
        $photo = $photoPath && Storage::disk(PdsPhotos::DISK)->exists($photoPath) ? Storage::disk(PdsPhotos::DISK)->path($photoPath) : null;
        $name = trim(($pds['identity']['surname'] ?? '').', '.($pds['identity']['first_name'] ?? ''), ', ');
        $filename = preg_replace('/[^\w .,-]/u', '', "PDS - {$name}") ?: 'PDS';

        return response($this->workbook->build($this->form->pages($pds), $photo), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.xlsx"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
