<?php

use App\Modules\Printing\PdfRenderer;
use App\Support\ApiProblem;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/** @return list<array{0: int, 1: int}> width and height of each page, in points */
function pdfPages(string $pdf): array
{
    expect($pdf)->toStartWith('%PDF-');
    preg_match_all('/\/MediaBox\s*\[0 0 ([\d.]+) ([\d.]+)\]/', $pdf, $boxes, PREG_SET_ORDER);

    return array_map(fn ($box) => [(int) round((float) $box[1]), (int) round((float) $box[2])], $boxes);
}

function htmlPage(string $body, string $style = ''): string
{
    return "<!doctype html><html><head><meta charset=\"utf-8\"><style>$style</style></head><body>$body</body></html>";
}

/** A program that stands in for the browser. */
function pretendBrowser(string $script): void
{
    $path = storage_path('framework/pretend-browser');
    File::put($path, "#!/bin/sh\n$script\n");
    chmod($path, 0700);
    config(['printing.chromium' => $path]);
}

beforeEach(function () {
    // A folder of its own, so tests running beside this one do not leave or find files in it.
    $this->storage = sys_get_temp_dir().'/pdf-test-'.uniqid();
    File::makeDirectory("$this->storage/framework", 0700, true);
    app()->useStoragePath($this->storage);
});

afterEach(function () {
    $left = File::isDirectory("$this->storage/framework/printing") ? File::directories("$this->storage/framework/printing") : [];
    File::deleteDirectory($this->storage);
    expect($left)->toBe([]);
});

it('prints each paper at its own size', function (string $paper, array $size) {
    expect(pdfPages(app(PdfRenderer::class)->render(htmlPage('<p>வணக்கம்</p>'), $paper)))->toBe([$size]);
})->with(['A4' => ['a4', [595, 842]], 'A5' => ['a5', [420, 595]]]);

it('cuts a receipt to its own length', function (string $paper, int $width) {
    $receipt = fn (int $lines) => pdfPages(app(PdfRenderer::class)->render(htmlPage(str_repeat('<div>பொருள் ₹10.00</div>', $lines), 'body{margin:0;font:12px/16px sans-serif}'), $paper));
    [$short, $long] = [$receipt(5), $receipt(105)];

    expect($short)->toHaveCount(1)->and($long)->toHaveCount(1)->and($short[0][0])->toBe($width)->and($long[0][0])->toBe($width)
        // 100 lines of 16 px are 1200 points.
        ->and($long[0][1] - $short[0][1])->toBeGreaterThanOrEqual(1197)->toBeLessThanOrEqual(1203)
        ->and($short[0][1])->toBeLessThan(80);
})->with(['80 mm' => ['thermal_80', 227], '58 mm' => ['thermal_58', 164]]);

it('carries on to more pages when a bill is long', function () {
    $rows = implode(array_map(fn ($n) => "<tr><td>வரி $n</td><td>₹10.00</td></tr>", range(1, 90)));
    $pages = pdfPages(app(PdfRenderer::class)->render(htmlPage("<table><thead><tr><th>பொருள்</th><th>தொகை</th></tr></thead><tbody>$rows</tbody></table>", '@page{margin:10mm}td{font:12px/18px sans-serif}'), 'a5'));

    expect(count($pages))->toBeGreaterThan(2)->and(array_unique($pages, SORT_REGULAR))->toBe([[420, 595]]);
});

it('fetches nothing from outside', function () {
    $log = storage_path('framework/outside.log');
    $router = storage_path('framework/outside.php');
    File::delete($log);
    File::put($router, '<?php file_put_contents('.var_export($log, true).', $_SERVER["REQUEST_URI"]."\n", FILE_APPEND);');
    $port = random_int(20000, 40000);
    $server = new Process([PHP_BINARY, '-S', "127.0.0.1:$port", $router]);
    $server->start();
    try {
        retry(50, fn () => file_get_contents("http://127.0.0.1:$port/reachable"), 100);
        $url = "http://127.0.0.1:$port";
        app(PdfRenderer::class)->render(htmlPage(
            "<img src=\"$url/picture\"><iframe src=\"$url/frame\"></iframe><link rel=stylesheet href=\"$url/style\">"
            ."<script>fetch('$url/script')</script><meta http-equiv=refresh content=\"0;url=$url/away\"><p>Bill</p>",
            "@import url($url/import);body{background:url($url/background)}",
        ), 'a4');
        expect(File::get($log))->toBe("/reachable\n");
    } finally {
        $server->stop();
        File::delete([$log, $router]);
    }
});

it('runs nothing that is in the page', function (string $paper) {
    $long = "document.body.style.height='9000mm'";
    $pages = pdfPages(app(PdfRenderer::class)->render(htmlPage("<p>Bill</p><script>$long</script><img src=\"data:,\" onerror=\"$long\">"), $paper));

    expect($pages)->toHaveCount(1)->and($pages[0][1])->toBeLessThan(850);
})->with(['a4', 'thermal_80']);

it('shows no file of the server', function () {
    $file = storage_path('framework/private-picture.svg');
    File::put($file, '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="3000"/>');
    try {
        expect(pdfPages(app(PdfRenderer::class)->render(htmlPage("<img src=\"file://$file\">"), 'a4')))->toHaveCount(1);
    } finally {
        File::delete($file);
    }
});

it('does not hand its secrets to the browser', function () {
    $seen = storage_path('framework/seen-by-browser');
    pretendBrowser('env > '.escapeshellarg($seen).'; exit 1');
    try {
        rescue(fn () => app(PdfRenderer::class)->render(htmlPage(''), 'a4'), report: false);
        expect(File::get($seen))->toContain('PATH=')->not->toContain('DB_PASSWORD')->not->toContain('APP_KEY');
    } finally {
        File::delete($seen);
    }
});

it('says that printing is not possible when the browser is missing or fails', function (?string $script) {
    config(['printing.timeout' => 1]);
    $script === null ? config(['printing.chromium' => '/nowhere/chromium']) : pretendBrowser($script);

    expect(fn () => app(PdfRenderer::class)->render(htmlPage('<p>Bill</p>'), 'a4'))
        ->toThrow(fn (ApiProblem $e) => expect($e->problemCode)->toBe('printing_unavailable')->and($e->status)->toBe(503));
})->with(['missing' => [null], 'fails' => ['exit 1'], 'makes nothing' => ['exit 0'], 'never ends' => ['exec sleep 30']]);

it('refuses a page it cannot make safe', function () {
    app(PdfRenderer::class)->render('<p>No head</p>', 'a4');
})->throws(LogicException::class);
