<?php

use App\Documents\FileText;
use App\School\SchoolStore;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** A one-page PDF with these lines, or whose page tree is its own child. */
function pdfFile(array $lines, bool $loop = false): string
{
    $words = implode(' 0 -14 Td ', array_map(fn (string $line) => "({$line}) Tj", $lines));
    $stream = "BT /F1 12 Tf 72 700 Td {$words} ET";
    $kids = $loop ? '2 0 R' : '3 0 R';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        "<< /Type /Pages /Kids [{$kids}] /Count 1 >>",
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = '';

    foreach ($objects as $index => $object) {
        $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
    }

    return $pdf."xref\n0 6\n0000000000 65535 f \n{$offsets}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF";
}

function wordFile(string $body, string $before = ''): string
{
    $path = tempnam(sys_get_temp_dir(), 'test');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('word/document.xml', '<?xml version="1.0"?>'.$before.'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006"><w:body>'.$body.'</w:body></w:document>');
    $zip->close();

    return tap(file_get_contents($path), fn () => unlink($path));
}

function wordText(string $text): string
{
    return "<w:p><w:r><w:t>{$text}</w:t></w:r></w:p>";
}

function sendWithFiles(array $files, array $overrides = [])
{
    return test()->withToken('s3cret')->postJson('/api/inbound/school-email', $overrides + [
        'message_id' => '<1@school.test>',
        'from' => 'office@school.test',
        'subject' => 'Newsletter',
        'text' => 'See attached.',
        'attachments' => count($files),
        'files' => array_map(fn (array $file) => ['name' => $file[0], 'type' => $file[1], 'content' => base64_encode($file[2])], $files),
    ]);
}

beforeEach(function () {
    config(['school.inbound_secret' => 's3cret', 'services.openrouter.key' => 'or-key']);
    app(SchoolStore::class)->saveSettings(schoolSettings());
    Http::fake(['openrouter.ai/*' => Http::response('', 500)]);
});

it('reads a PDF', function () {
    expect(app(FileText::class)->read(pdfFile(['Hats on Friday', 'Bring a coat']), 'pdf'))->toMatch('/^Hats on Friday\s+Bring a coat$/');
});

it('reads a Word file, with tables by row and text boxes once', function () {
    $cell = fn (string $text) => '<w:tc>'.wordText($text).'</w:tc>';
    $box = '<w:p><w:r><mc:AlternateContent><mc:Choice>'.wordText('Boxed').'</mc:Choice><mc:Fallback>'.wordText('Boxed').'</mc:Fallback></mc:AlternateContent></w:r></w:p>';
    $table = '<w:tbl><w:tr>'.$cell('Monday').$cell('PE').'</w:tr><w:tr>'.$cell('Tuesday').$cell('Library').'</w:tr></w:tbl>';

    $text = app(FileText::class)->read(wordFile(wordText('Hats &amp; coats').$table.$box.wordText('Bye')), 'docx');

    expect(preg_split('/\n+/', $text))->toBe(['Hats & coats', 'Monday | PE |', 'Tuesday | Library |', 'Boxed', 'Bye']);
});

it('gives up on a file that is broken, empty or made to do harm', function (string $bytes, string $type) {
    expect(app(FileText::class)->read($bytes, $type))->toBeNull();
})->with([
    'not a PDF' => ['hello', 'pdf'],
    'not a Word file' => ['hello', 'docx'],
    'a PDF with no words' => [fn () => pdfFile([]), 'pdf'],
    'a PDF that goes round in circles' => [fn () => pdfFile(['x'], loop: true), 'pdf'],
    'a Word file with a DOCTYPE' => [fn () => wordFile(wordText('&x;'), '<!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/hostname">]>'), 'docx'],
    'a Word file that unpacks to too much' => [fn () => wordFile(str_repeat(' ', 9 * 1024 * 1024).wordText('x')), 'docx'],
]);

it('has the model read the words in attachments along with the email', function () {
    sendWithFiles([["News\nletter.pdf", 'pdf', pdfFile(['Hats on Friday'])], ['scan.pdf', 'pdf', pdfFile([])]])->assertStatus(202);

    Http::assertSent(fn (Request $request) => str_contains($request['messages'][1]['content'], "See attached.\n\nAttachment: News letter.pdf\n\nHats on Friday"));

    // Kept with the email, so trying again reads them too. The scan is the one still unread.
    expect(app(SchoolStore::class)->emails()[0])
        ->text->toContain('Hats on Friday')
        ->attachments->toBe(1);
});

it('leaves out files from someone who is not allowed', function () {
    sendWithFiles([['a.pdf', 'pdf', pdfFile(['Hats'])]], ['from' => 'someone@else.test'])->assertJson(['status' => 'ignored']);

    expect(app(SchoolStore::class)->emails()[0])->text->toBe('See attached.')->attachments->toBe(1);
});

it('keeps only so much of the attachments', function () {
    config(['school.max_attachment_characters' => 6]);
    sendWithFiles([['a.pdf', 'pdf', pdfFile(['Hats on'])], ['b.pdf', 'pdf', pdfFile(['Coats'])]]);

    expect(app(SchoolStore::class)->emails()[0])
        ->text->toBe("See attached.\n\nAttachment: a.pdf\n\nHats o")
        ->cut->toBeTrue()
        ->attachments->toBe(1);
});
