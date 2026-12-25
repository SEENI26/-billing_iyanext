<?php

use App\Modules\Import\CsvReader;
use App\Modules\Import\UnreadableFile;

function csvRows(string $text): array
{
    return iterator_to_array(CsvReader::fromString($text)->rows());
}

it('reads a file as Excel saves it, with Tamil names', function () {
    $csv = CsvReader::fromString("\u{FEFF}Name,பெயர்\r\nRice,\"அரிசி, பொன்னி\"\r\n");
    expect($csv->headings())->toBe(['Name', 'பெயர்'])->and(iterator_to_array($csv->rows()))->toBe([2 => ['Rice', 'அரிசி, பொன்னி']]);
});

it('finds out what separates the cells', function (string $mark) {
    expect(csvRows("Name{$mark}\"Unit, or pack\"\nRice{$mark}Kg\n"))->toBe([2 => ['Rice', 'Kg']]);
})->with([',', ';', "\t"]);

it('counts lines as an editor does, past long cells and empty rows', function () {
    expect(csvRows("Name,Note\nA,\"one\ntwo\"\"quoted\"\"\"\n,\n\nB,x\n"))->toBe([2 => ['A', "one\ntwo\"quoted\""], 6 => ['B', 'x']]);
});

it('refuses what is not UTF-8 text', function (string $bytes) {
    expect(fn () => CsvReader::fromString($bytes))->toThrow(UnreadableFile::class, 'CSV UTF-8');
})->with(['windows' => "Name\nCaf\xE9\n", 'utf-16' => "\xFF\xFEN\0a\0", 'utf-16 without mark' => "N\0a\0", 'excel file' => "PK\x03\x04\0\0"]);

it('makes a file no spreadsheet will run', function () {
    $text = CsvReader::write([['Name', 'Problem'], ['=1+1', '-5'], ['@a', '+x'], ["\tb", '12.5']]);
    expect($text)->toBe("\u{FEFF}Name,Problem\n'=1+1,-5\n'@a,'+x\n\"'\tb\",12.5\n");
});
