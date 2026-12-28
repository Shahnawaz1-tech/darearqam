<?php

use App\Models\Notice;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AttendanceAlertRaised;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->madrasa = attendanceMadrasa();
    ['tenant' => $this->tenant, 'teacher' => $this->teacher] = $this->madrasa;
    $this->tell = function (User $user, string $title, string $category = 'attendance', ?Tenant $tenant = null, string $url = '/teacher/attendance'): string {
        $user->notifyNow(new AttendanceAlertRaised(($tenant ?? $this->tenant)->id, $title, 'Text', $url, 'Open', null, $category), ['database']);

        return (string) DB::table('notifications')->where('notifiable_id', $user->id)->where('data', 'like', "%{$title}%")->value('id');
    };
});

test('everybody has a page with the own notifications', function (string $role) {
    $user = member($this->tenant, $role);
    ($this->tell)($user, 'For me');
    ($this->tell)($this->madrasa['teacher'], 'For the teacher');
    openAs($user, $this->tenant)->get('/notifications')->assertOk()->assertInertia(fn (Assert $page) => $page->component('notifications/index')->has('items.data', 1)->where('items.data.0.title', 'For me')->where('unread', 1));
    $this->getJson('/notifications/recent')->assertOk()->assertJsonPath('unread_count', 1)->assertJsonPath('notifications.0.title', 'For me')->assertJsonMissing(['title' => 'For the teacher']);
})->with([Tenant::ROLE_OWNER, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT]);

test('reading, removing and reading all touch only the own ones of this madrasa', function () {
    $other = Tenant::create(['name' => 'Second Madrasa']);
    $other->users()->attach($this->teacher, ['role' => Tenant::ROLE_STAFF]);
    $first = ($this->tell)($this->teacher, 'First');
    $second = ($this->tell)($this->teacher, 'Second', 'leave');
    $away = ($this->tell)($this->teacher, 'Elsewhere', 'attendance', $other);
    $owners = ($this->tell)($this->madrasa['owner'], 'Not yours');
    $unread = fn (): array => DB::table('notifications')->whereNull('read_at')->pluck('id')->sort()->values()->all();

    openAs($this->teacher, $this->tenant)->getJson('/notifications/recent')->assertJsonPath('unread_count', 2)->assertJsonMissing(['title' => 'Elsewhere']);
    $this->postJson("/notifications/{$first}/read")->assertOk()->assertJsonPath('unread_count', 1);
    $this->postJson("/notifications/{$owners}/read")->assertOk();
    $this->deleteJson("/notifications/{$away}")->assertOk();
    $this->deleteJson("/notifications/{$owners}")->assertOk();
    expect($unread())->toBe(collect([$second, $away, $owners])->sort()->values()->all());
    $this->postJson('/notifications/read-all')->assertOk()->assertJsonPath('unread_count', 0);
    expect($unread())->toBe(collect([$away, $owners])->sort()->values()->all());
    $this->deleteJson("/notifications/{$second}")->assertOk();
    expect(DB::table('notifications')->count())->toBe(3);
});

test('the page narrows by group and by unread', function () {
    ($this->tell)($this->teacher, 'About leave', 'leave');
    ($this->tell)($this->teacher, 'About something', 'made-up');
    $read = ($this->tell)($this->teacher, 'About attendance');
    openAs($this->teacher, $this->tenant)->postJson("/notifications/{$read}/read");
    $titles = fn (string $query) => fn (Assert $page) => $page->where('items.data', fn ($rows): bool => collect($rows)->pluck('title')->sort()->values()->all() === $this->expected);
    foreach (['category=leave' => ['About leave'], 'category=other' => ['About something'], 'show=unread' => ['About leave', 'About something'], 'category=nonsense' => ['About attendance', 'About leave', 'About something']] as $query => $this->expected) {
        $this->get("/notifications?{$query}")->assertInertia($titles($query));
    }
});

test('a link to another website is never followed', function () {
    ($this->tell)($this->teacher, 'Away', url: '//evil.example/x');
    openAs($this->teacher, $this->tenant)->getJson('/notifications/recent')->assertJsonPath('notifications.0.action_url', '/dashboard');
});

test('the bell shows the newest first, notices and messages together', function () {
    openAs($this->madrasa['owner'], $this->tenant);
    $notice = fn (string $title, int $hours) => owned($this->tenant, Notice::class, ['title' => $title, 'body' => 'Text', 'is_published' => true, 'published_at' => now()->subHours($hours)]);
    $notice('Old notice', 48);
    $notice('Fresh notice', 1);
    ($this->tell)($this->teacher, 'Yesterday');
    DB::table('notifications')->update(['created_at' => now()->subDay()]);
    ($this->tell)($this->teacher, 'Just now');

    $titles = openAs($this->teacher, $this->tenant)->getJson('/notifications/recent')->assertOk()->json('notifications.*.title');
    expect($titles)->toBe(['Just now', 'Fresh notice', 'Yesterday', 'Old notice']);
});

test('new notices reach the people of the class and nobody else', function () {
    $child = $this->madrasa['students'][0];
    $parent = member($this->tenant, Tenant::ROLE_PARENT);
    owned($this->tenant, StudentGuardian::class, ['student_id' => $child->id, 'user_id' => $parent->id, 'name' => 'Father', 'relationship' => 'father']);
    $notice = fn (string $title, ?int $classId) => owned($this->tenant, Notice::class, ['title' => $title, 'body' => 'Text', 'audience' => 'class', 'class_id' => $classId, 'is_published' => true, 'published_at' => '2026-03-10']);
    $mine = $notice('For Ula', $this->madrasa['class']->id);
    $notice('For Sania', $this->madrasa['other']->id);
    foreach ([[$parent, "/parent/children/{$child->id}?view=notices"], [$this->teacher, '/teacher/notices']] as [$user, $url]) {
        openAs($user, $this->tenant)->getJson('/notifications/recent')->assertJsonPath('notifications.0.title', 'For Ula')->assertJsonPath('notifications.0.action_url', $url)->assertJsonPath('unread_count', 1)->assertJsonMissing(['title' => 'For Sania']);
        $this->get($url)->assertOk();
        $this->get('/notifications')->assertInertia(fn (Assert $page) => $page->where('unread', 1)->has('notices', 1)->where('notices.0.title', 'For Ula'));
        $this->get('/notifications?category=leave')->assertInertia(fn (Assert $page) => $page->has('notices', 0));
        $this->postJson("/notifications/live-notice-{$mine->id}/read")->assertJsonPath('unread_count', 0);
        $this->flushSession();
    }
});
