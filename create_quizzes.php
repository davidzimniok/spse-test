<?php
/**
 * Vytvoří 2 testy (Quiz) pro každé téma kurzu 2627-ZPI3:
 *   - Test 1: 5 náhodných otázek ze VŠECH předchozích témat (přeskočí se u tématu 1)
 *   - Test 2: 5 náhodných otázek z předchozích témat + aktuálního tématu
 *
 * Testy jsou skryté před studenty, časový limit 5 minut, sekvenční navigace
 * (nelze se vracet mezi otázkami).
 *
 * Spuštění (test na 1 téma):
 *   php /var/www/html/local/create_quizzes.php 1
 *
 * Spuštění na všechna témata:
 *   php /var/www/html/local/create_quizzes.php
 *
 * Vyžaduje, aby import_questions.php už proběhl (kategorie otázek musí existovat).
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$courseid = 37;
$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
$coursecontext = context_course::instance($course->id);

$USER = get_admin();
if (!$USER) {
    cli_error('Nenalezen admin ucet.');
}

$onlyTopic = isset($argv[1]) ? (int)$argv[1] : null;

// --- Najdi kategorie otázek podle názvu "01 ...", "02 ..." atd. ---
$cats = $DB->get_records_sql(
    "SELECT id, name FROM {question_categories} WHERE contextid = ?",
    [$coursecontext->id]
);
$topicCategoryId = [];
foreach ($cats as $c) {
    if (preg_match('/^0?(\d+)\s/u', $c->name, $m)) {
        $topicCategoryId[(int)$m[1]] = $c->id;
    }
}
ksort($topicCategoryId);
echo "Nalezene kategorie otazek: " . count($topicCategoryId) . "/9\n";
foreach ($topicCategoryId as $num => $id) {
    echo "  téma $num -> category id $id\n";
}
if (count($topicCategoryId) < 9) {
    echo "VAROVANI: chybi nektere kategorie - zkontroluj import_questions.php vystup.\n";
}
echo "\n";

$topicNames = [
  1 => 'Seznámení s programem Octave/Matlab',
  2 => 'Vzorkování a kvantování',
  3 => 'Přímá digitální syntéza',
  4 => 'Syntéza a analýza signálu',
  5 => 'Digitální filtry',
  6 => 'Modulace',
  7 => 'Radarová a vysokofrekvenční technika',
  8 => 'Mobilní síť',
  9 => 'IoT technologie',
];

function add_quiz(stdClass $course, int $sectionnum, string $name): stdClass {
    global $DB;

    $moduleinfo = new stdClass();
    $moduleinfo->modulename = 'quiz';
    $moduleinfo->module = $DB->get_field('modules', 'id', ['name' => 'quiz']);
    $moduleinfo->course = $course->id;
    $moduleinfo->section = $sectionnum;
    $moduleinfo->name = $name;
    $moduleinfo->intro = '';
    $moduleinfo->introformat = FORMAT_HTML;
    $moduleinfo->introeditor = ['text' => '', 'format' => FORMAT_HTML];
    $moduleinfo->visible = 0;
    $moduleinfo->visibleoncoursepage = 0;
    $moduleinfo->cmidnumber = '';
    $moduleinfo->groupmode = 0;
    $moduleinfo->groupingid = 0;
    $moduleinfo->completion = 0;

    // Časování a chování
    $moduleinfo->timeopen = 0;
    $moduleinfo->timeclose = 0;
    $moduleinfo->timelimit = 300; // 5 minut
    $moduleinfo->overduehandling = 'autosubmit';
    $moduleinfo->graceperiod = 0;
    $moduleinfo->preferredbehaviour = 'deferredfeedback';
    $moduleinfo->canredoquestions = 0;
    $moduleinfo->attempts = 1;
    $moduleinfo->attemptonlast = 0;
    $moduleinfo->grademethod = 1; // QUIZ_GRADEHIGHEST
    $moduleinfo->grade = 100;
    $moduleinfo->decimalpoints = 2;
    $moduleinfo->questiondecimalpoints = -1;

    // Review options - vypnuto vse (zobrazi se az pripadne rucne pozdeji)
    $moduleinfo->reviewattempt = 0;
    $moduleinfo->reviewcorrectness = 0;
    $moduleinfo->reviewmarks = 0;
    $moduleinfo->reviewspecificfeedback = 0;
    $moduleinfo->reviewgeneralfeedback = 0;
    $moduleinfo->reviewrightanswer = 0;
    $moduleinfo->reviewoverallfeedback = 0;

    $moduleinfo->questionsperpage = 1;
    $moduleinfo->navmethod = 'seq'; // NELZE se vracet mezi otazkami
    $moduleinfo->shuffleanswers = 1;
    $moduleinfo->password = '';
    $moduleinfo->subnet = '';
    $moduleinfo->browsersecurity = '-';
    $moduleinfo->delay1 = 0;
    $moduleinfo->delay2 = 0;
    $moduleinfo->showuserpicture = 0;
    $moduleinfo->showblocks = 0;
    $moduleinfo->completionattemptsexhausted = 0;
    $moduleinfo->completionminattempts = 0;
    $moduleinfo->allowofflineattempts = 0;

    create_module($moduleinfo);

    $quiz = $DB->get_record('quiz', ['course' => $course->id, 'name' => $name], '*', MUST_EXIST);
    return $quiz;
}

function distribute_random_questions(stdClass $quiz, array $categoryIds, int $total): void {
    $n = count($categoryIds);
    if ($n === 0) {
        return;
    }
    $base = intdiv($total, $n);
    $remainder = $total % $n;
    $i = 0;
    foreach ($categoryIds as $catid) {
        $count = $base + ($i < $remainder ? 1 : 0);
        $i++;
        if ($count > 0) {
            quiz_add_random_questions($quiz, 0, $catid, $count, false);
        }
    }
}

foreach ($topicNames as $num => $tname) {
    if ($onlyTopic !== null && $num !== $onlyTopic) {
        continue;
    }
    if (!isset($topicCategoryId[$num])) {
        echo "Téma $num: kategorie otázek nenalezena, přeskakuji.\n";
        continue;
    }

    echo "== Téma $num: $tname ==\n";

    $prevCats = [];
    for ($i = 1; $i < $num; $i++) {
        if (isset($topicCategoryId[$i])) {
            $prevCats[] = $topicCategoryId[$i];
        }
    }
    $prevPlusCurCats = $prevCats;
    $prevPlusCurCats[] = $topicCategoryId[$num];

    if (!empty($prevCats)) {
        try {
            $quizA = add_quiz($course, $num, sprintf('%02d-T1 Test (opakování předchozích témat)', $num));
            distribute_random_questions($quizA, $prevCats, 5);
            echo "  [quiz] {$quizA->name}\n";
        } catch (\Throwable $e) {
            echo "  CHYBA (Test 1): " . $e->getMessage() . "\n";
            if (property_exists($e, 'debuginfo')) {
                echo "  DEBUGINFO: " . $e->debuginfo . "\n";
            }
        }
    } else {
        echo "  (Téma $num nemá předchozí látku - test 'opakování' se nevytváří)\n";
    }

    try {
        $quizB = add_quiz($course, $num, sprintf('%02d-T2 Test (předchozí + aktuální téma)', $num));
        distribute_random_questions($quizB, $prevPlusCurCats, 5);
        echo "  [quiz] {$quizB->name}\n";
    } catch (\Throwable $e) {
        echo "  CHYBA (Test 2): " . $e->getMessage() . "\n";
        if (property_exists($e, 'debuginfo')) {
            echo "  DEBUGINFO: " . $e->debuginfo . "\n";
        }
    }
}

rebuild_course_cache($course->id, true);
echo "\nHotovo.\n";
