<?php
/* Writes the table reference in docs/database.md from the development database. Run after a migration: php scripts/db-docs.php */

require __DIR__.'/../backend/vendor/autoload.php';
(require __DIR__.'/../backend/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$file = __DIR__.'/../docs/database.md';
$mark = '<!-- Below this line: written by scripts/db-docs.php -->';
$out = '';
foreach (Schema::getTables(DB::getDatabaseName()) as $table) {
    $name = $table['name'];
    $points = [];
    foreach (Schema::getForeignKeys($name) as $key) {
        $points[] = implode(', ', $key['columns']).' → '.$key['foreign_table'].' ('.implode(', ', $key['foreign_columns']).')';
    }
    $unique = array_map(fn ($i) => implode(', ', $i['columns']), array_filter(Schema::getIndexes($name), fn ($i) => $i['unique'] && ! $i['primary']));
    $other = array_map(fn ($i) => implode(', ', $i['columns']), array_filter(Schema::getIndexes($name), fn ($i) => ! $i['unique']));
    $out .= "\n### $name\n\n| Column | Type | Empty allowed |\n|---|---|---|\n";
    foreach (Schema::getColumns($name) as $c) {
        $out .= "| {$c['name']} | {$c['type']} | ".($c['nullable'] ? 'yes' : 'no')." |\n";
    }
    $out .= "\n";
    foreach (['Unique' => $unique, 'Index' => $other, 'Points to' => $points] as $title => $list) {
        $out .= $list ? "- $title: ".implode('; ', $list)."\n" : '';
    }
}
$head = explode($mark, file_get_contents($file))[0];
file_put_contents($file, $head.$mark."\n".$out);
echo count(Schema::getTables(DB::getDatabaseName()))." tables written\n";
