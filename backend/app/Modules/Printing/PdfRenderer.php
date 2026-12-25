<?php

namespace App\Modules\Printing;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/** Turns a finished page into a PDF with a headless Chromium. The page can load nothing and run nothing. */
class PdfRenderer
{
    /** Width and height in millimetres; a receipt is as long as what is on it. */
    private const PAPERS = ['a4' => [210, 297], 'a5' => [148, 210], 'thermal_80' => [80, null], 'thermal_58' => [58, null]];

    private const START = '<head>';

    /** @param  string  $html  a whole page, with its pictures and fonts inside it; margins are the page's own */
    public function render(string $html, string $paper): string
    {
        $browser = config('printing.chromium');
        if (! $browser || ! is_executable($browser)) {
            Log::error('PDFs cannot be made: set CHROMIUM_PATH to a headless Chromium.');

            throw new PrintingUnavailable;
        }

        $page = $this->prepared($html, $paper);
        $folder = storage_path('framework/printing/'.Str::random(24));
        File::makeDirectory($folder, 0700, true);

        try {
            File::put("$folder/page.html", $page);
            $process = new Process([$browser, ...$this->options($folder), "file://$folder/page.html"], $folder, $this->environment($folder), timeout: config('printing.timeout'));
            $process->mustRun();

            return File::get("$folder/page.pdf");
        } catch (Throwable $e) {
            // The browser's own words may repeat parts of a bill, so they are left out.
            Log::error('A PDF could not be made.', ['paper' => $paper, 'problem' => $e instanceof ProcessTimedOutException ? 'took too long' : $e::class, 'exit' => isset($process) ? $process->getExitCode() : null]);

            throw new PrintingUnavailable;
        } finally {
            File::deleteDirectory($folder);
        }
    }

    /** Adds the paper size, and rules that stop the page from loading or running anything. */
    private function prepared(string $html, string $paper): string
    {
        [$width, $height] = self::PAPERS[$paper];
        if (! str_contains($html, self::START)) {
            throw new LogicException('A page to print needs a <head>.');
        }

        $nonce = Str::random(24);
        $scripts = $height ? "'none'" : "'nonce-$nonce'";
        $first = "<meta http-equiv=\"Content-Security-Policy\" content=\"default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:; script-src $scripts\">";
        $first .= $height
            ? "<style>@page{size:{$width}mm {$height}mm}</style>"
            // One long page: measured at its real width, once the letters are there.
            : "<style>@page{margin:0}html{width:{$width}mm}</style><script nonce=\"$nonce\">addEventListener('load',()=>document.fonts.ready.then(()=>{"
                ."const s=document.createElement('style');s.textContent='@page{size:{$width}mm '+(Math.ceil(document.documentElement.getBoundingClientRect().height*25.4/96)+1)+'mm}';document.head.append(s)}))</script>";

        return Str::replaceFirst(self::START, self::START.$first, $html);
    }

    private function options(string $folder): array
    {
        return [
            '--headless', '--disable-gpu', '--no-first-run', '--disable-extensions', '--disable-background-networking', '--disable-sync', '--disable-breakpad',
            "--user-data-dir=$folder/profile",
            // Nothing can be reached: no name is looked up, and every address goes to a closed door.
            '--host-resolver-rules=MAP * ~NOTFOUND', '--proxy-server=127.0.0.1:1', '--proxy-bypass-list=<-loopback>',
            // Lets the letters load and the receipt be measured before it prints.
            '--virtual-time-budget=5000',
            '--no-pdf-header-footer', "--print-to-pdf=$folder/page.pdf",
        ];
    }

    /** The browser gets no passwords or keys: everything of ours is taken out of what it can see. */
    private function environment(string $folder): array
    {
        $ours = array_keys(getenv() + $_ENV + $_SERVER);

        return ['PATH' => '/usr/local/bin:/usr/bin:/bin', 'HOME' => $folder, 'TMPDIR' => $folder, 'LANG' => 'en_US.UTF-8'] + array_fill_keys(array_filter($ours, is_string(...)), false);
    }
}
