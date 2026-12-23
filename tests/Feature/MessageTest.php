<?php

use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Notice;
use App\Models\ParentMessage;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\Thread;
use App\Models\ThreadMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->madrasa = Tenant::create(['name' => 'Message Madrasa']);
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
    $this->teacher = member($this->madrasa, Tenant::ROLE_STAFF);
    $this->studentUser = member($this->madrasa, Tenant::ROLE_STUDENT);
    [$this->father, $this->mother] = [member($this->madrasa, Tenant::ROLE_PARENT), member($this->madrasa, Tenant::ROLE_PARENT)];
    $class = fn (string $name): MadrasaClass => owned($this->madrasa, MadrasaClass::class, ['name' => $name, 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    [$this->class, $this->otherClass] = [$class('Ula'), $class('Sania')];
    DB::table('teacher_class')->insert(['tenant_id' => $this->madrasa->id, 'user_id' => $this->teacher->id, 'class_id' => $this->class->id]);
    $this->student = owned($this->madrasa, Student::class, ['name' => 'Bilal', 'status' => 'active', 'class_id' => $this->class->id, 'user_id' => $this->studentUser->id]);
    $this->stranger = owned($this->madrasa, Student::class, ['name' => 'Hamza', 'status' => 'active', 'class_id' => $this->otherClass->id]);
    foreach ([$this->father, $this->mother] as $parent) {
        owned($this->madrasa, StudentGuardian::class, ['student_id' => $this->student->id, 'user_id' => $parent->id, 'name' => $parent->name, 'relationship' => 'parent']);
    }
    $this->text = ['subject' => 'Fees', 'body' => 'When is the last date?'];
});

test('a parent asks, the teacher answers, and only that parent reads it', function () {
    $url = "/parent/children/{$this->student->id}/messages";
    openAs($this->father, $this->madrasa)->post($url, $this->text)->assertSessionHasNoErrors()->assertRedirect();
    $question = ParentMessage::withoutGlobalScopes()->sole();
    expect($question)->direction->toBe('in')->sender_id->toBe($this->father->id)->guardian_name->toBe($this->father->name);

    openAs($this->teacher, $this->madrasa)->get('/teacher/messages?state=waiting')->assertInertia(fn (Assert $page) => $page
        ->component('messages/index')->has('conversations.data', 1)
        ->where('conversations.data.0.student', 'Bilal')->where('conversations.data.0.isNew', true)->where('conversations.data.0.waiting', true));
    $this->get("/teacher/messages/{$question->id}")->assertInertia(fn (Assert $page) => $page
        ->component('messages/show')->where('conversation.canReply', true)->has('messages', 1));
    $this->post("/teacher/messages/{$question->id}/reply", ['body' => 'On the tenth.'])->assertSessionHasNoErrors();
    $this->get('/teacher/messages?state=waiting')->assertInertia(fn (Assert $page) => $page->has('conversations.data', 0));
    $this->get('/teacher/messages')->assertInertia(fn (Assert $page) => $page
        ->where('conversations.data.0.last', 'On the tenth.')->where('conversations.data.0.isNew', false));

    openAs($this->father, $this->madrasa)->get('/parent/dashboard')->assertInertia(fn (Assert $page) => $page->where('children.0.unreadMessages', 1));
    $this->get("{$url}/{$question->id}")->assertInertia(fn (Assert $page) => $page
        ->component('parent/message')->has('messages', 2)
        ->where('messages.0.mine', true)->where('messages.0.read', true)
        ->where('messages.1.author', $this->teacher->name)->where('messages.1.body', 'On the tenth.'));
    $this->get('/parent/dashboard')->assertInertia(fn (Assert $page) => $page->where('children.0.unreadMessages', 0));

    openAs($this->mother, $this->madrasa)->get($url)->assertInertia(fn (Assert $page) => $page->has('conversations.data', 0));
    $this->get("{$url}/{$question->id}")->assertNotFound();
    $this->post("{$url}/{$question->id}/reply", ['body' => 'Hello'])->assertNotFound();
});

test('a message from the madrasa reaches both parents', function () {
    openAs($this->teacher, $this->madrasa)->get("/teacher/messages?for_class={$this->class->id}")->assertInertia(fn (Assert $page) => $page
        ->missing('students')
        ->reloadOnly('students', fn (Assert $reload) => $reload->has('students', 1)->where('students.0.hasParent', true)));
    $this->post('/teacher/messages', [...$this->text, 'student_id' => $this->student->id])->assertSessionHasNoErrors();
    $message = ParentMessage::withoutGlobalScopes()->sole();
    $url = "/parent/children/{$this->student->id}/messages/{$message->id}";

    openAs($this->mother, $this->madrasa)->get($url)->assertOk();
    $this->post("{$url}/reply", ['body' => 'Thank you'])->assertSessionHasNoErrors();
    openAs($this->father, $this->madrasa)->get($url)->assertInertia(fn (Assert $page) => $page
        ->has('messages', 2)->where('messages.1.author', $this->mother->name));
});

test('nothing is sent when no parent could read it', function () {
    openAs($this->owner, $this->madrasa)->post('/admin/messages', [...$this->text, 'student_id' => $this->stranger->id])->assertSessionHasErrors('student_id');

    // A guardian whose account is not a parent here cannot open the portal.
    owned($this->madrasa, StudentGuardian::class, ['student_id' => $this->stranger->id, 'user_id' => User::factory()->create()->id, 'name' => 'Uncle', 'relationship' => 'uncle']);
    $this->post('/admin/messages', [...$this->text, 'student_id' => $this->stranger->id])->assertSessionHasErrors('student_id');
    expect(ParentMessage::withoutGlobalScopes()->count())->toBe(0);

    $old = owned($this->madrasa, ParentMessage::class, ['student_id' => $this->stranger->id, 'class_id' => $this->otherClass->id, 'guardian_name' => 'Uncle', 'direction' => 'in', ...$this->text]);
    $this->get("/admin/messages/{$old->id}")->assertInertia(fn (Assert $page) => $page->where('conversation.canReply', false));
    $this->post("/admin/messages/{$old->id}/reply", ['body' => 'Hello'])->assertSessionHasErrors('body');
});

test('staff write only about students they may see', function () {
    $other = Tenant::create(['name' => 'Other Madrasa']);
    $foreignClass = owned($other, MadrasaClass::class, ['name' => 'Secret', 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    $foreignStudent = owned($other, Student::class, ['name' => 'Secret', 'status' => 'active', 'class_id' => $foreignClass->id]);
    $about = fn (Tenant $madrasa, Student $student): ParentMessage => owned($madrasa, ParentMessage::class, ['student_id' => $student->id, 'class_id' => $student->class_id, 'guardian_name' => 'X', 'direction' => 'in', ...$this->text]);
    [$mine, $notMine, $foreign] = [$about($this->madrasa, $this->student), $about($this->madrasa, $this->stranger), $about($other, $foreignStudent)];

    openAs($this->teacher, $this->madrasa)->get('/teacher/messages')->assertInertia(fn (Assert $page) => $page->has('conversations.data', 1));
    $this->get("/teacher/messages/{$notMine->id}")->assertForbidden();
    $this->post("/teacher/messages/{$notMine->id}/reply", ['body' => 'Hello'])->assertForbidden();
    $this->post('/teacher/messages', [...$this->text, 'student_id' => $this->stranger->id])->assertForbidden();
    $this->get("/teacher/messages?for_class={$this->otherClass->id}")->assertInertia(fn (Assert $page) => $page
        ->reloadOnly('students', fn (Assert $reload) => $reload->has('students', 0)));

    openAs($this->owner, $this->madrasa)->get("/admin/messages/{$foreign->id}")->assertNotFound();
    $this->post("/admin/messages/{$foreign->id}/reply", ['body' => 'Hello'])->assertForbidden();
    $this->post('/admin/messages', [...$this->text, 'student_id' => $foreignStudent->id])->assertForbidden();

    $city = Branch::query()->create(['tenant_id' => $this->madrasa->id, 'name' => 'City']);
    openAs(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $city), $this->madrasa)
        ->get('/admin/messages')->assertInertia(fn (Assert $page) => $page->has('conversations.data', 0));
    $this->get("/admin/messages/{$mine->id}")->assertForbidden();

    foreach ([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_COMPUTER_OPERATOR] as $role) {
        openAs(member($this->madrasa, $role), $this->madrasa)->get("/teacher/messages/{$mine->id}")->assertForbidden();
        $this->get("/admin/messages/{$mine->id}")->assertForbidden();
    }
    // A parent cannot write about a child who is not theirs.
    openAs($this->father, $this->madrasa)->post("/parent/children/{$this->stranger->id}/messages", $this->text)->assertNotFound();
});

test('a class discussion: staff start it, students of the class answer, staff remove', function () {
    openAs($this->teacher, $this->madrasa)->post('/teacher/discussions', ['class_id' => $this->class->id, 'title' => 'Exam week', 'body' => 'Any questions?'])->assertSessionHasNoErrors();
    $thread = Thread::withoutGlobalScopes()->sole();

    openAs($this->studentUser, $this->madrasa)->get('/student/discussions')->assertInertia(fn (Assert $page) => $page
        ->component('student/discussions')->has('discussions.data', 1)->where('discussions.data.0.last', 'Any questions?'));
    $this->post("/student/threads/{$thread->id}/reply", ['body' => 'Which chapters?'])->assertSessionHasNoErrors();
    $this->get("/student/discussions/{$thread->id}")->assertInertia(fn (Assert $page) => $page
        ->component('student/discussion')->has('messages', 2)
        ->where('messages.0.staff', true)->where('messages.1.staff', false)->where('messages.1.mine', true));

    openAs($this->teacher, $this->madrasa)->get("/teacher/discussions/{$thread->id}")->assertInertia(fn (Assert $page) => $page->has('messages', 2));
    $this->post("/teacher/discussions/{$thread->id}/reply", ['body' => 'One to three.'])->assertSessionHasNoErrors();
    $answer = ThreadMessage::withoutGlobalScopes()->where('tag', ThreadMessage::STUDENT)->sole();
    $this->delete("/teacher/discussions/{$thread->id}/messages/{$answer->id}")->assertSessionHas('success');
    expect(ThreadMessage::withoutGlobalScopes()->count())->toBe(2);
    $this->delete("/teacher/discussions/{$thread->id}")->assertRedirect('/teacher/discussions');
    expect(ThreadMessage::withoutGlobalScopes()->count())->toBe(0);
});

test('a class discussion stays in its class, branch and madrasa', function () {
    $other = Tenant::create(['name' => 'Other Madrasa']);
    $foreignClass = owned($other, MadrasaClass::class, ['name' => 'Secret', 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    $foreign = owned($other, Thread::class, ['class_id' => $foreignClass->id, 'title' => 'Secret']);
    $thread = owned($this->madrasa, Thread::class, ['class_id' => $this->otherClass->id, 'title' => 'Not ours']);
    $mine = owned($this->madrasa, Thread::class, ['class_id' => $this->class->id, 'title' => 'Ours']);
    $message = owned($this->madrasa, ThreadMessage::class, ['thread_id' => $thread->id, 'body' => 'Hidden']);
    $new = fn (int $class) => ['class_id' => $class, 'title' => 'X', 'body' => 'Y'];

    openAs($this->teacher, $this->madrasa)->get('/teacher/discussions')->assertInertia(fn (Assert $page) => $page->has('discussions.data', 1));
    $this->get("/teacher/discussions/{$thread->id}")->assertForbidden();
    $this->post("/teacher/discussions/{$thread->id}/reply", ['body' => 'Hello'])->assertForbidden();
    $this->delete("/teacher/discussions/{$thread->id}")->assertForbidden();
    // A message of another discussion cannot be removed through mine.
    $this->delete("/teacher/discussions/{$mine->id}/messages/{$message->id}")->assertNotFound();
    $this->post('/teacher/discussions', $new($this->otherClass->id))->assertForbidden();

    openAs($this->owner, $this->madrasa)->get("/admin/discussions/{$foreign->id}")->assertNotFound();
    $this->post('/admin/discussions', $new($foreignClass->id))->assertForbidden();
    $city = Branch::query()->create(['tenant_id' => $this->madrasa->id, 'name' => 'City']);
    openAs(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $city), $this->madrasa)->get("/admin/discussions/{$mine->id}")->assertForbidden();

    openAs($this->studentUser, $this->madrasa)->get("/student/discussions/{$thread->id}")->assertNotFound();
    $this->post("/student/threads/{$thread->id}/reply", ['body' => 'Hello'])->assertNotFound();
    $this->get("/teacher/discussions/{$mine->id}")->assertForbidden();
});

test('a notice for another class is not shown to parents', function () {
    $notice = fn (string $title, array $more = []) => tap(owned($this->madrasa, Notice::class, ['title' => $title, 'type' => 'general', 'is_published' => true, 'published_at' => now()]),
        fn (Notice $notice) => $notice->forceFill($more)->saveQuietly());
    $notice('Everyone');
    $notice('Ula only', ['audience' => 'class', 'class_id' => $this->class->id]);
    $notice('Sania only', ['audience' => 'class', 'class_id' => $this->otherClass->id]);

    openAs($this->father, $this->madrasa)->get("/parent/children/{$this->student->id}")
        ->assertInertia(fn (Assert $page) => $page->has('notices', 2));
});
