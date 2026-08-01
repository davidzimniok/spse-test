<?php
/**
 * Jednorázový import GIFT banky otázek do Moodle question bank kurzu 2627-ZPI3.
 *
 * Spuštění:
 *   php /var/www/html/local/import_questions.php /tmp/import/otazky.gift
 *
 * POZOR: spouštěj jen JEDNOU. Opakované spuštění vytvoří duplicitní otázky
 * a duplicitní kategorie (GIFT import nekontroluje duplicity).
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/question/format/gift/format.php');
require_once($CFG->dirroot . '/question/editlib.php');

$courseid = 37;
$giftfile = $argv[1] ?? null;
if (!$giftfile || !is_file($giftfile)) {
    cli_error("Zadej cestu k GIFT souboru jako 1. argument.");
}

$USER = get_admin();
if (!$USER) {
    cli_error('Nenalezen admin ucet.');
}

$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
$coursecontext = context_course::instance($course->id);

$defaultcategory = question_get_default_category($coursecontext->id, true);
if (!$defaultcategory) {
    cli_error('Nepodarilo se ziskat vychozi kategorii otazek pro kurz.');
}

$qformat = new qformat_gift();
$qformat->setCategory($defaultcategory);
$qformat->setContexts([$coursecontext]);
$qformat->setCourse($course);
$qformat->setFilename($giftfile);
$qformat->setRealfilename(basename($giftfile));
$qformat->setMatchgrades('error');
$qformat->setCatfromfile(true);
$qformat->setContextfromfile(false);
$qformat->setStoponerror(true);

echo "Spoustim import...\n";

if (!$qformat->importpreprocess()) {
    cli_error('Import preprocess selhal.');
}
if (!$qformat->importprocess()) {
    cli_error('Import selhal (chyba v GIFT souboru?).');
}
$qformat->importpostprocess();

echo "Import dokoncen.\n\n";
echo "Vytvorene kategorie otazek v kontextu kurzu:\n";

$cats = $DB->get_records_sql(
    "SELECT id, name, parent FROM {question_categories} WHERE contextid = ? ORDER BY parent, name",
    [$coursecontext->id]
);
foreach ($cats as $c) {
    $cnt = $DB->count_records('question', ['category' => $c->id]);
    echo "  id={$c->id} parent={$c->parent} \"{$c->name}\" ($cnt otazek)\n";
}
