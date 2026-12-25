<?php

namespace App\Modules\Import;

use Generator;

/** Reads CSV files as Excel, Google Sheets and LibreOffice save them, and writes ones they open safely. */
class CsvReader
{
    private const BOM = "\u{FEFF}";

    /** @var list<string> */
    private array $headings = [];

    private string $separator;

    private function __construct(private string $text)
    {
        $this->separator = $this->findSeparator();
        foreach ($this->records() as $cells) {
            $this->headings = array_map(trim(...), $cells);
            break;
        }
    }

    public static function fromString(string $bytes): self
    {
        $text = str_starts_with($bytes, self::BOM) ? substr($bytes, 3) : $bytes;
        if (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            throw new UnreadableFile(__('This file cannot be read. In Excel, choose Save As and then "CSV UTF-8".'));
        }

        return new self(str_replace(["\r\n", "\r"], "\n", $text));
    }

    /** @return list<string> */
    public function headings(): array
    {
        return $this->headings;
    }

    /** @return Generator<int, list<string>> line number in the file => cells, without empty rows */
    public function rows(): Generator
    {
        $first = true;
        foreach ($this->records() as $line => $cells) {
            if (! $first) {
                yield $line => $cells;
            }
            $first = false;
        }
    }

    /** @param  iterable<list<string>>  $rows */
    public static function write(iterable $rows): string
    {
        $file = fopen('php://temp', 'r+');
        fwrite($file, self::BOM);
        foreach ($rows as $row) {
            fputcsv($file, array_map(self::harmless(...), $row), escape: '');
        }
        rewind($file);

        return stream_get_contents($file);
    }

    /** Undoes harmless(), for a file that comes back mended. */
    public static function plain(string $cell): string
    {
        return preg_match('/^\'[=+\-@\t\r]/', $cell) ? substr($cell, 1) : $cell;
    }

    /** A spreadsheet would run a cell that starts like a formula. */
    private static function harmless(string $cell): string
    {
        return preg_match('/^[=+\-@\t\r]/', $cell) && ! is_numeric($cell) ? "'$cell" : $cell;
    }

    /** @return Generator<int, list<string>> every row with something in it, the headings first */
    private function records(): Generator
    {
        [$start, $line] = [0, 1];
        $file = fopen('php://temp', 'r+');
        fwrite($file, $this->text);
        rewind($file);
        while (($cells = fgetcsv($file, null, $this->separator, '"', '')) !== false) {
            $end = ftell($file);
            if (trim(implode('', array_map(strval(...), $cells))) !== '') {
                yield $line => array_map(strval(...), $cells);
            }
            $line += substr_count($this->text, "\n", $start, $end - $start);
            $start = $end;
        }
        fclose($file);
    }

    /** Excel uses whatever the computer's region says. The heading row shows which. */
    private function findSeparator(): string
    {
        $first = preg_replace('/"[^"]*"/', '', strtok(ltrim($this->text), "\n") ?: '');
        $counts = array_map(fn ($mark) => substr_count($first, $mark), [',' => ',', ';' => ';', "\t" => "\t"]);
        arsort($counts);

        return (string) array_key_first($counts);
    }
}
