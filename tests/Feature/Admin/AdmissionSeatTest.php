<?php

use App\Models\Student;

/** What the admission form sends for a new child. */
function seatForm(array $here, $class, string $name, array $change = []): array
{
    return [
        'admission_mode' => '1', 'name' => $name, 'father_name' => 'Father', 'gender' => 'male', 'status' => 'active', 'class_id' => $class->id,
        'academic_session_id' => $here['now']->id, 'admission_date' => now()->toDateString(), 'date_of_birth' => '2015-03-15', 'phone' => '0300'.random_int(1000000, 9999999),
        'emergency_contact' => '03007654321', 'address' => 'School Road', 'parent_declaration_accepted' => '1', ...$change,
    ];
}

beforeEach(function () {
    $this->here = academy();
    $this->class = classIn($this->here, 'Hifz');
    $this->a = sectionIn($this->class, 'A', ['capacity' => 1, 'sort_order' => 1]);
    $this->b = sectionIn($this->class, 'B', ['capacity' => 1, 'sort_order' => 2]);
    $this->admit = fn (string $name, array $change = []) => openAs($this->here['owner'], $this->here['tenant'])
        ->post(route('admin.students.store'), seatForm($this->here, $this->class, $name, $change));
    $this->sectionOf = fn (string $name): ?string => Student::query()->where('name', $name)->sole()->section?->name;
});

test('the sections of a class fill up one after the other, and then the class is full', function () {
    ($this->admit)('First')->assertSessionHasNoErrors();
    ($this->admit)('Second')->assertSessionHasNoErrors();
    expect(($this->sectionOf)('First'))->toBe('A')->and(($this->sectionOf)('Second'))->toBe('B');

    ($this->admit)('Third')->assertSessionHasErrors('section_id');
    expect(Student::query()->where('name', 'Third')->exists())->toBeFalse();

    // A seat that becomes free is given again.
    Student::query()->where('name', 'First')->sole()->update(['status' => 'inactive']);
    ($this->admit)('Third')->assertSessionHasNoErrors();
    expect(($this->sectionOf)('Third'))->toBe('A');
});

test('a chosen section is kept, and a full one is refused even when the page still offered it', function () {
    ($this->admit)('First', ['section_id' => $this->b->id])->assertSessionHasNoErrors();
    expect(($this->sectionOf)('First'))->toBe('B');
    ($this->admit)('Second', ['section_id' => $this->b->id])->assertSessionHasErrors();
    expect(Student::query()->count())->toBe(1);
});

test('a closed section and one of another branch are passed over', function () {
    $this->a->update(['is_active' => false]);
    $this->b->update(['branch_id' => $this->here['south']->id]);
    $c = sectionIn($this->class, 'C', ['sort_order' => 3]);
    ($this->admit)('First', ['branch_id' => $this->here['north']->id])->assertSessionHasNoErrors();
    expect(($this->sectionOf)('First'))->toBe($c->name);
});

test('saving a student again leaves the section as it is', function () {
    ($this->admit)('First')->assertSessionHasNoErrors();
    $first = Student::query()->sole();
    openAs($this->here['owner'], $this->here['tenant'])->patch(route('admin.students.update', $first), seatForm($this->here, $this->class, 'First', ['phone' => '03111234567']))->assertSessionHasNoErrors();
    expect($first->fresh()->section_id)->toBe($this->a->id);
});
