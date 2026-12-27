<?php

namespace App\Http\Controllers;

use App\Enums\FilePurpose;
use App\Services\Files\PrivateFiles;
use Illuminate\Http\Request;

final class PrivateFileController extends Controller
{
    public function upload(Request $request, string $tenant, FilePurpose $purpose, PrivateFiles $files)
    {
        $request->validate(['file' => ['required', 'file', 'max:10240']]);
        $file = $files->upload($request->user(), $purpose, $request->file('file'));

        return response()->json(['identifier' => $file->identifier], 201);
    }

    public function download(Request $request, string $tenant, string $identifier, PrivateFiles $files)
    {
        [$file, $bytes] = $files->read($request->user(), $identifier);

        $disposition = $file->purpose === FilePurpose::CustodyReceiptPdf && $request->boolean('visualizar')
            ? 'inline' : 'attachment';

        return response($bytes, 200, [
            'Content-Type' => $file->mime_type,
            'Content-Disposition' => $disposition.'; filename="'.$file->identifier.match ($file->mime_type) {
                'image/png' => '.png',
                'image/jpeg' => '.jpg',
                'application/pdf' => '.pdf',
                'application/vnd.ms-excel.sheet.macroEnabled.12' => '.xlsm',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => '.xlsx',
            }.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
