<?php

use App\Models\Exam;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\WifaqEntry;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
 * SQLite compares letter case and digit scripts exactly, so the spelling cases
 * below only prove something on MySQL, whose collation treats them as equal.
 */

/**
 * A student with a published result on the madrasa's website. The lookup is
 * where that result comes from: an internal exam, a Wifaq exam the madrasa
 * entered itself, or a result announced by Wifaq under its own roll number.
 *
 * @param  array<string, ?string>  $numbers
 */
function lookupResult(string $lookup, array $numbers, string $wifaqRoll = '501'): Student
{
    $tenant = Tenant::create(['name' => 'Lookup Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    config(['madrasa.public_tenant_id' => $tenant->id]);
    $class = MadrasaClass::create(['name' => 'Lookup Class', 'is_active' => true]);
    $student = Student::create(['class_id' => $class->id, 'name' => 'Looked Up Student', ...$numbers]);

    if ($lookup === 'announced') {
        WifaqEntry::create([
            'student_id' => $student->id, 'year' => 1448, 'level' => 'mutawassitah',
            'roll_number' => $wifaqRoll, 'outcome' => 'passed', 'published_at' => now(),
        ]);

        return $student;
    }

    $exam = Exam::create([
        'class_id' => $class->id, 'title' => 'Published Exam', 'is_published' => true,
        'type' => $lookup === 'wifaq' ? 'wifaq' : 'annual',
    ]);
    $subject = Subject::create(['class_id' => $class->id, 'name' => 'Quran', 'total_marks' => 100, 'passing_marks' => 40, 'is_active' => true]);
    Result::create(['exam_id' => $exam->id, 'student_id' => $student->id, 'subject_id' => $subject->id, 'marks_obtained' => 80]);

    return $student;
}

function submitLookup(string $lookup, string $roll, string $reg): TestResponse
{
    $route = $lookup === 'internal' ? 'results.internal' : 'results.wifaq';

    return test()->from('/')->post(route($route), ['roll' => $roll, 'reg' => $reg])->assertRedirect('/');
}

function expectResultShown(string $lookup, TestResponse $response): void
{
    $key = $lookup === 'internal' ? 'result' : 'wifaq';

    $response->assertSessionMissing("{$key}_error")
        ->assertSessionHas("{$key}_data", fn (array $data): bool => $data['name'] === 'Looked Up Student');
}

function expectResultRefused(string $lookup, TestResponse $response): void
{
    $key = $lookup === 'internal' ? 'result' : 'wifaq';

    $response->assertSessionMissing("{$key}_data")
        ->assertSessionHas("{$key}_error", __('result.not_found'));
}

dataset('lookups', ['internal', 'wifaq', 'announced']);

/* One identifier as it is stored, and the same one typed another way. */
dataset('spellings', [
    'exactly the same' => ['ADM-1', 'ADM-1'],
    'letter case' => ['ADM-1', 'adm-1'],
    'Urdu digits' => ['501', '۵۰۱'],
    'Arabic digits' => ['501', '٥٠١'],
    'full-width characters' => ['ADM-1', 'ＡＤＭ-１'],
    'accent' => ['ADM-1', 'ÁDM-1'],
    'zero-width space' => ['ADM-1', "ADM\u{200B}-1"],
    'vowel mark' => ['501', "501\u{064E}"],
]);

test('public result lookup fails closed when no public tenant is configured', function () {
    config(['madrasa.public_tenant_id' => null]);

    expectResultRefused('internal', submitLookup('internal', 'R-100', 'REG-100'));
});

test('public result lookup rejects identical roll and registration numbers', function () {
    config(['madrasa.public_tenant_id' => 1]);

    expectResultRefused('wifaq', submitLookup('wifaq', 'SAME-100', 'SAME-100'));
});

test('one admission number cannot fill both boxes, however it is spelled', function (string $lookup, string $stored, string $typed) {
    lookupResult($lookup, ['admission_number' => $stored], wifaqRoll: $stored);

    expectResultRefused($lookup, submitLookup($lookup, $stored, $typed));
    expectResultRefused($lookup, submitLookup($lookup, $typed, $stored));
})->with('lookups')->with('spellings');

test('one number held in two columns is still one identifier', function (string $lookup) {
    lookupResult($lookup, ['roll_number' => 'AB-7', 'registration_number' => 'ab-7'], wifaqRoll: 'AB-7');

    expectResultRefused($lookup, submitLookup($lookup, 'AB-7', 'ab-7'));
})->with('lookups')->skip(fn () => DB::getDriverName() !== 'mysql', 'SQLite counts these as two numbers.');

test('a box the database reads as blank does not match a blank number', function (string $lookup) {
    $student = lookupResult($lookup, ['admission_number' => 'ADM-1'], wifaqRoll: 'ADM-1');
    // Forms save a blank as null; older or hand-edited rows may hold ''.
    DB::table('students')->where('id', $student->id)->update(['registration_number' => '']);

    // An Arabic vowel mark on its own survives trimming.
    expectResultRefused($lookup, submitLookup($lookup, 'ADM-1', "\u{064E}"));
})->with('lookups');

test('two different numbers of one student still open the result', function (string $lookup, array $numbers, string $roll, string $reg) {
    lookupResult($lookup, $numbers);

    expectResultShown($lookup, submitLookup($lookup, $roll, $reg));
})->with(['internal', 'wifaq'])->with([
    'roll and registration number' => [['roll_number' => 'R-10', 'registration_number' => 'REG-10'], 'R-10', 'REG-10'],
    'roll and admission number, no registration number' => [['roll_number' => 'R-10', 'admission_number' => 'ADM-10'], 'R-10', 'ADM-10'],
    'admission and registration number' => [['admission_number' => 'ADM-10', 'registration_number' => 'REG-10'], 'ADM-10', 'REG-10'],
]);

test('a Wifaq roll number with any of the student\'s own numbers opens the announced result', function (string $column) {
    lookupResult('announced', [$column => 'N-10']);

    expectResultShown('announced', submitLookup('announced', '501', 'N-10'));
})->with(['wifaq_registration_number', 'registration_number', 'admission_number']);

test('two different numbers may still be typed in another spelling', function (string $lookup) {
    lookupResult($lookup, ['roll_number' => '501', 'admission_number' => 'ADM-10']);

    expectResultShown($lookup, submitLookup($lookup, '۵۰۱', 'adm-10'));
})->with('lookups')->skip(fn () => DB::getDriverName() !== 'mysql', 'SQLite does not match another spelling.');

test('the website answers a lookup in the language it opens in', function () {
    lookupResult('announced', ['admission_number' => 'ADM-1', 'registration_number' => 'REG-1']);
    app()->setLocale('en');
    $urdu = trans('result.not_found', [], 'ur');
    expect($urdu)->not->toBe(trans('result.not_found', [], 'en'));

    // Urdu until the visitor chooses, then the language chosen.
    $this->from('/')->post(route('results.wifaq'), ['roll' => '999', 'reg' => 'ADM-1'])->assertSessionHas('wifaq_error', $urdu);
    $this->from('/')->post(route('results.wifaq'), ['roll' => '501', 'reg' => 'ADM-1'])
        ->assertSessionHas('wifaq_data', fn (array $data): bool => preg_match('/[a-z]/i', $data['course'].$data['outcome']) === 0);
    $this->withSession(['locale' => 'en'])->from('/')->post(route('results.wifaq'), ['roll' => '999', 'reg' => 'ADM-1'])
        ->assertSessionHas('wifaq_error', trans('result.not_found', [], 'en'));
});
