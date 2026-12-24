<?php

use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\WifaqEntry;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    $this->student = $this->mine['main']['student'];
    $this->student->update(['gender' => 'male']);
    openAs($this->mine['owner'], $this->mine['tenant']);
});

/** Put students on a list the way the office does it. */
function wifaqAdd(array $students, string $level = 'mutawassitah', int $year = 1448)
{
    return test()->post(route('admin.wifaq.store'), ['year' => $year, 'level' => $level, 'student_ids' => array_map(fn (Student $student) => $student->id, $students)]);
}

/** @param array<int, array<string, mixed>> $rows */
function wifaqSave(array $rows, string $level = 'mutawassitah', int $year = 1448)
{
    return test()->put(route('admin.wifaq.save'), ['year' => $year, 'level' => $level, 'rows' => $rows]);
}

function entryOf(Student $student): WifaqEntry
{
    return WifaqEntry::query()->where('student_id', $student->id)->sole();
}

function upload(string $csv, string $level = 'mutawassitah', int $year = 1448)
{
    return test()->post(route('admin.wifaq.import'), ['year' => $year, 'level' => $level, 'file' => UploadedFile::fake()->createWithContent('list.csv', $csv)]);
}

test('the list names what is missing, by the rules of each darja', function (): void {
    wifaqAdd([$this->student])->assertSessionHasNoErrors();

    $missing = function (string $level = 'mutawassitah'): array {
        $found = [];
        $this->get(route('admin.wifaq.index', ['year' => 1448, 'level' => $level]))
            ->assertInertia(function (Assert $page) use (&$found): void {
                $page->component('wifaq/index')->where('rows.total', 1);
                $found = $page->toArray()['props']['rows']['data'][0]['missing'];
            });

        return $found;
    };

    // A first registration needs the B-form details, and boys a photo.
    expect($missing())->toBe(['bForm', 'dateOfBirth', 'photo']);

    $this->student->update(['b_form' => '3520212345671', 'date_of_birth' => '2012-03-04', 'photo' => 'students/photo.jpg']);
    expect($missing())->toBe([]);
    $this->get(route('admin.wifaq.index', ['year' => 1448]))->assertInertia(fn (Assert $page) => $page
        ->where('filters.level', 'mutawassitah')->where('rows.data.0.bForm', '35202-1234567-1')->where('summary.missing', 0));

    // A girl is never asked for a photo.
    $this->student->update(['gender' => 'female', 'photo' => null]);
    expect($missing())->toBe([]);

    // A higher darja is admitted by registration number instead.
    wifaqAdd([$this->student], 'aliya_2');
    expect($missing('aliya_2'))->toBe(['registrationNumber']);
    $this->student->update(['wifaq_registration_number' => 'W-1']);
    expect($missing('aliya_2'))->toBe([]);
});

test('students are added once, and only from what the person may see', function (): void {
    $other = $this->mine['second']['student'];
    openAs($this->mine['main']['admin'], $this->mine['tenant']);

    wifaqAdd([$this->student, $other])->assertSessionHasErrors('student_ids');
    expect(WifaqEntry::query()->count())->toBe(0);

    wifaqAdd([$this->student])->assertSessionHasNoErrors();
    wifaqAdd([$this->student])->assertSessionHasNoErrors();
    wifaqAdd([$this->student], 'hifz')->assertSessionHasNoErrors();
    expect(WifaqEntry::query()->count())->toBe(2);

    openAs($this->mine['owner'], $this->mine['tenant']);
    wifaqAdd([$other])->assertSessionHasNoErrors();

    // The branch admin sees their branch's student only, and cannot touch the other.
    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    $this->get(route('admin.wifaq.index', ['year' => 1448, 'level' => 'mutawassitah']))->assertInertia(fn (Assert $page) => $page
        ->where('rows.total', 1)->where('rows.data.0.studentId', $this->student->id));
    $entry = entryOf($other);
    $this->delete(route('admin.wifaq.destroy', $entry))->assertNotFound();
    wifaqSave([['id' => $entry->id, 'roll_number' => '9']])->assertNotFound();
    $csv = $this->get(route('admin.wifaq.export', ['year' => 1448, 'level' => 'mutawassitah']))->assertOk()->streamedContent();
    expect($csv)->toContain($this->student->name)->not->toContain($other->name);
    expect($entry->fresh()->roll_number)->toBeNull();

});

test('numbers and results are saved together or not at all', function (): void {
    $second = $this->mine['second']['student'];
    $second->update(['gender' => 'male']);
    wifaqAdd([$this->student, $second]);
    $one = entryOf($this->student);
    $two = entryOf($second);

    wifaqSave([
        ['id' => $one->id, 'registration' => 'W-100', 'roll_number' => '501', 'marks_obtained' => 450, 'marks_total' => 600, 'grade' => 'جید', 'outcome' => 'passed'],
        ['id' => $two->id, 'roll_number' => '501'],
    ])->assertSessionHasErrors("rows.{$two->id}.roll_number");
    expect($one->fresh()->roll_number)->toBeNull();

    wifaqSave([['id' => $one->id, 'registration' => 'W-100'], ['id' => $two->id, 'registration' => 'W-100']])->assertSessionHasErrors("rows.{$two->id}.registration");
    wifaqSave([['id' => $one->id, 'marks_obtained' => 700, 'marks_total' => 600, 'outcome' => 'passed']])->assertSessionHasErrors("rows.{$one->id}.marks_obtained");
    wifaqSave([['id' => $one->id, 'marks_obtained' => 300]])->assertSessionHasErrors("rows.{$one->id}.outcome");
    wifaqSave([['id' => $one->id, 'outcome' => 'excellent']])->assertSessionHasErrors('rows.0.outcome');

    wifaqSave([['id' => $one->id, 'registration' => 'W-100', 'roll_number' => '501', 'marks_obtained' => 450, 'marks_total' => 600, 'grade' => 'جید', 'outcome' => 'passed']])->assertSessionHasNoErrors();
    expect($one->fresh())->roll_number->toBe('501')->marks_obtained->toBe(450)->grade->toBe('جید')->outcome->toBe('passed')
        ->and($this->student->fresh()->wifaq_registration_number)->toBe('W-100');

    // Only what is sent changes.
    wifaqSave([['id' => $one->id, 'grade' => 'ممتاز']])->assertSessionHasNoErrors();
    expect($one->fresh())->roll_number->toBe('501')->marks_obtained->toBe(450)->grade->toBe('ممتاز');
});

test('families and the website see a result only while it is published', function (): void {
    config(['madrasa.public_tenant_id' => $this->mine['tenant']->id]);
    wifaqAdd([$this->student]);
    $entry = entryOf($this->student);
    $publish = fn (bool $show) => $this->post(route('admin.wifaq.publish'), ['year' => 1448, 'level' => 'mutawassitah', 'publish' => $show]);

    $publish(true)->assertSessionHasErrors('message');
    wifaqSave([['id' => $entry->id, 'registration' => 'W-100', 'roll_number' => '501', 'marks_obtained' => 450, 'marks_total' => 600, 'outcome' => 'passed']]);

    $parent = member($this->mine['tenant'], Tenant::ROLE_PARENT);
    StudentGuardian::create(['student_id' => $this->student->id, 'user_id' => $parent->id, 'name' => $parent->name, 'relationship' => 'Father']);
    $lookUp = fn (string $reg = 'W-100') => $this->from('/')->post(route('results.wifaq'), ['roll' => '501', 'reg' => $reg]);
    $atParent = function (int $count) use ($parent): void {
        openAs($parent, $this->mine['tenant']);
        $this->get(route('parent.children.show', $this->student))->assertInertia(fn (Assert $page) => $page->has('wifaqResults', $count));
        openAs($this->mine['owner'], $this->mine['tenant']);
    };

    $lookUp()->assertSessionHas('wifaq_error');
    $atParent(0);

    $publish(true)->assertSessionHasNoErrors();
    $lookUp()->assertSessionHas('wifaq_data', fn (array $data) => $data['name'] === $this->student->name && $data['announced']['obtained'] === 450 && $data['announced']['outcome'] === 'Pass');
    $lookUp('W-999')->assertSessionHas('wifaq_error');
    $atParent(1);

    // A published result is locked and cannot be removed.
    wifaqSave([['id' => $entry->id, 'marks_obtained' => 100]])->assertSessionHasErrors("rows.{$entry->id}.marks_obtained");
    $this->delete(route('admin.wifaq.destroy', $entry))->assertSessionHasErrors('message');

    $publish(false)->assertSessionHasNoErrors();
    $lookUp()->assertSessionHas('wifaq_error');
    wifaqSave([['id' => $entry->id, 'marks_obtained' => 460]])->assertSessionHasNoErrors();
    $this->delete(route('admin.wifaq.destroy', $entry))->assertSessionHasNoErrors();
    expect(WifaqEntry::query()->count())->toBe(0);
});

test('the downloaded list can be filled in and uploaded again', function (): void {
    $second = $this->mine['second']['student'];
    $this->student->update(['admission_number' => 'A-1']);
    $second->update(['admission_number' => 'A-2', 'gender' => 'male']);
    wifaqAdd([$this->student, $second]);
    $one = entryOf($this->student);
    $two = entryOf($second);

    $csv = $this->get(route('admin.wifaq.export', ['year' => 1448, 'level' => 'mutawassitah']))->assertOk()->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF")->toContain('Wifaq roll number', 'A-1', 'A-2');

    // Untouched, there is nothing in it to save.
    upload($csv)->assertSessionHasErrors('file');
    expect($one->fresh()->outcome)->toBeNull();

    upload("Admission number,Wifaq roll number,Marks obtained,Total marks,Result,Wifaq registration number\nA-1,501,450,600,Pass,W-1\nA-2,502,,,,")
        ->assertSessionHasNoErrors();
    expect($one->fresh())->roll_number->toBe('501')->outcome->toBe('passed')->marks_total->toBe(600)
        ->and($two->fresh())->roll_number->toBe('502')->outcome->toBeNull()
        ->and($this->student->fresh()->wifaq_registration_number)->toBe('W-1');

    // A fresh download uploaded as it is changes nothing and complains of nothing.
    $again = $this->get(route('admin.wifaq.export', ['year' => 1448, 'level' => 'mutawassitah']))->streamedContent();
    upload($again)->assertSessionHasNoErrors();
    expect($one->fresh())->roll_number->toBe('501')->outcome->toBe('passed');

    // Urdu headings and words, matched by roll number.
    upload("وفاق رول نمبر;حاصل کردہ نمبر;کل نمبر;نتیجہ\n502;200;600;ناکام")->assertSessionHasNoErrors();
    expect($two->fresh())->outcome->toBe('failed')->marks_obtained->toBe(200);

    // One bad row and nothing is saved.
    upload("Admission number,Grade,Result\nA-1,Good,Pass\nA-9,Good,Pass")->assertSessionHasErrors('file');
    upload("Admission number,Marks obtained,Total marks,Result\nA-1,10,600,Pass\nA-2,700,600,Pass")->assertSessionHasErrors('file');
    upload("Something,else\n1,2")->assertSessionHasErrors('file');
    expect($one->fresh())->grade->toBeNull()->marks_obtained->toBe(450);
});

test('the printed list keeps boys and girls apart and is for admins only', function (): void {
    $second = $this->mine['second']['student'];
    $second->update(['gender' => 'female']);
    wifaqAdd([$this->student, $second]);
    $print = fn (array $more = []) => $this->get(route('admin.wifaq.print', ['year' => 1448, 'level' => 'mutawassitah', ...$more]));

    $print()->assertOk()->assertSee($this->student->name)->assertSee($second->name)->assertSee('Boys')->assertSee('Girls')->assertSee('Paste photo');
    wifaqSave([['id' => entryOf($second)->id, 'roll_number' => '7', 'outcome' => 'passed']]);
    $print(['sheet' => 'results'])->assertOk()->assertSee($second->name)->assertDontSee($this->student->name)->assertSee('not a Wifaq certificate');

    foreach ([Tenant::ROLE_STAFF, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT] as $role) {
        openAs(member($this->mine['tenant'], $role), $this->mine['tenant']);
        $this->get(route('admin.wifaq.index'))->assertForbidden();
        $print()->assertForbidden();
        wifaqAdd([$this->student], 'hifz')->assertForbidden();
    }
});

test('another madrasa cannot reach a list, a student or a result', function (): void {
    wifaqAdd([$this->student]);
    $entry = entryOf($this->student);
    wifaqSave([['id' => $entry->id, 'registration' => 'W-100', 'roll_number' => '501', 'outcome' => 'passed']]);
    $this->post(route('admin.wifaq.publish'), ['year' => 1448, 'level' => 'mutawassitah', 'publish' => true]);

    $theirs = moneyMadrasa('Theirs');
    openAs($theirs['owner'], $theirs['tenant']);

    wifaqAdd([$this->student])->assertSessionHasErrors('student_ids');
    wifaqSave([['id' => $entry->id, 'roll_number' => '1']])->assertNotFound();
    $this->delete(route('admin.wifaq.destroy', $entry))->assertNotFound();
    $this->post(route('admin.wifaq.publish'), ['year' => 1448, 'level' => 'mutawassitah', 'publish' => false])->assertSessionHasErrors('message');
    $this->get(route('admin.wifaq.index', ['year' => 1448, 'level' => 'mutawassitah']))->assertInertia(fn (Assert $page) => $page->where('rows.total', 0));

    // Its website does not show the first madrasa's published result.
    config(['madrasa.public_tenant_id' => $theirs['tenant']->id]);
    $this->from('/')->post(route('results.wifaq'), ['roll' => '501', 'reg' => 'W-100'])->assertSessionHas('wifaq_error');

    // The same registration number is free in the second madrasa.
    wifaqAdd([$theirs['main']['student']]);
    $own = WifaqEntry::query()->sole();
    wifaqSave([['id' => $own->id, 'registration' => 'W-100', 'roll_number' => '501']])->assertSessionHasNoErrors();
});

test('a result card prints one recorded result, for those who may see the student', function (): void {
    $second = $this->mine['second']['student'];
    wifaqAdd([$this->student, $second]);
    $one = entryOf($this->student);
    $two = entryOf($second);
    $card = fn (WifaqEntry $entry) => $this->get(route('admin.wifaq.card', $entry));

    // Nothing to print before a result is recorded.
    $card($one)->assertNotFound();
    wifaqSave([['id' => $one->id, 'registration' => 'W-100', 'roll_number' => '501', 'marks_obtained' => 450, 'marks_total' => 600, 'outcome' => 'passed']]);
    wifaqSave([['id' => $two->id, 'outcome' => 'failed']]);
    $card($one)->assertOk()
        ->assertSee($this->student->name)->assertSee(['501', '450', '600', 'W-100', 'Pass', 'not a Wifaq certificate'])
        ->assertDontSee($second->name);

    // A branch admin prints their own branch's cards only.
    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    $card($one)->assertOk();
    $card($two)->assertNotFound();

    openAs(member($this->mine['tenant'], Tenant::ROLE_PARENT), $this->mine['tenant']);
    $card($one)->assertForbidden();

    $theirs = moneyMadrasa('Theirs');
    openAs($theirs['owner'], $theirs['tenant']);
    $card($one)->assertNotFound();
});
