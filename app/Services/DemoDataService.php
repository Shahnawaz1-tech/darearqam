<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Exam;
use App\Models\Fee;
use App\Models\FeeStructure;
use App\Models\MadrasaClass;
use App\Models\Notice;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\FeeLedger;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DemoDataService
{
    private const DEMO_TAG = 'DEMO-';

    private array $maleNames = [
        'احمد علی', 'محمد عمر', 'عبداللہ خان', 'بلال احمد', 'زید حسین',
        'حمزہ رضا', 'یوسف اقبال', 'طلحہ فاروق', 'عثمان شاہ', 'سفیان ملک',
        'نعمان طارق', 'اویس کریم', 'عبدالرحمان', 'فیصل عمران', 'خالد محمود',
        'سعد اللہ', 'واجد حسن', 'ارسلان خان', 'جنید احمد', 'شہزاد علی',
        'عاصم نور', 'رمضان گل', 'تیمور اختر', 'قاسم ندیم', 'حارث حیدر',
        'مصطفیٰ رؤف', 'صہیب انور', 'علی رضا', 'آدم فیاض', 'بکر صدیق',
        'عمران زبیر', 'سلمان چودھری', 'اسامہ شیخ', 'نادر محمود', 'شعیب صادق',
        'روحان انصاری', 'اشفاق مغل', 'مازن الیاس', 'واثق امین', 'صدام ریاض',
        'عماد گیلانی', 'ریحان سلطان', 'ضیاء الحق', 'فرقان نجمی', 'اقبال یاسین',
        'معاذ حنیف', 'وقاص کمال', 'نبیل اشرف', 'سجاد میر', 'تقدیر باجوہ',
    ];

    private array $fatherNames = [
        'محمد اکرم', 'علی احمد', 'حسین خان', 'فاروق احمد', 'اختر علی',
        'رضا محمود', 'اقبال خان', 'عمران فاروق', 'خان محمد', 'طارق ملک',
        'کریم بخش', 'شاہ محمد', 'ندیم احمد', 'حیدر علی', 'نور محمد',
        'اللہ بخش', 'حسن خان', 'ارشاد احمد', 'احسان اللہ', 'ظفر علی',
        'نجم الدین', 'رؤف میاں', 'انور علی', 'فیاض احمد', 'صادق خان',
    ];

    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array<string, int> */
    public function status(): array
    {
        $tenant = $this->tenantContext->current();
        if ($tenant === null) {
            return $this->emptyStatus();
        }

        return [
            'has_demo' => Student::where('tenant_id', $tenant->id)->where('is_demo', true)->exists() ? 1 : 0,
            'students' => Student::where('tenant_id', $tenant->id)->where('is_demo', true)->count(),
            'classes' => MadrasaClass::where('tenant_id', $tenant->id)->where('is_demo', true)->count(),
            'subjects' => Subject::where('tenant_id', $tenant->id)->where('is_demo', true)->count(),
            'attendance' => Attendance::where('tenant_id', $tenant->id)->where('is_demo', true)->count(),
            'fees' => StudentFeeInvoice::where('tenant_id', $tenant->id)->where('is_demo', true)->count(),
            'exams' => Exam::where('tenant_id', $tenant->id)->where('is_demo', true)->count(),
            'results' => Result::where('tenant_id', $tenant->id)->where('is_demo', true)->count(),
            'notices' => Notice::where('tenant_id', $tenant->id)->where('is_demo', true)->count(),
            'last_generated' => Student::where('tenant_id', $tenant->id)->where('is_demo', true)->max('created_at'),
        ];
    }

    public function generate(User $actor): void
    {
        $tenant = $this->tenantContext->current();
        if ($tenant === null) {
            throw new \RuntimeException('No active tenant.');
        }

        // Prevent duplicate generation
        if (Student::where('tenant_id', $tenant->id)->where('is_demo', true)->exists()) {
            throw new \RuntimeException('Demo data already exists. Remove it first before regenerating.');
        }

        DB::transaction(function () use ($tenant, $actor): void {
            $this->createDemoData($tenant, $actor);
        });

        Log::info('Demo data generated.', [
            'tenant_id' => $tenant->id,
            'actor_id' => $actor->id,
        ]);
    }

    public function remove(User $actor): void
    {
        $tenant = $this->tenantContext->current();
        if ($tenant === null) {
            throw new \RuntimeException('No active tenant.');
        }

        DB::transaction(function () use ($tenant): void {
            $this->deleteDemoData($tenant);
        });

        Log::info('Demo data removed.', [
            'tenant_id' => $tenant->id,
            'actor_id' => $actor->id,
        ]);
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function createDemoData(Tenant $tenant, User $actor): void
    {
        // 1. Classes
        $classData = [
            ['ناظرہ — جماعت اول', 'nazra'],
            ['ناظرہ — جماعت دوم', 'nazra'],
            ['حفظ — صبح', 'hifz'],
            ['حفظ — شام', 'hifz'],
            ['تجوید — بنیادی', 'tajweed'],
            ['درسِ نظامی — سال اول', 'dars_e_nizami'],
            ['درسِ نظامی — سال دوم', 'dars_e_nizami'],
            ['عربی زبان — ابتدائی', 'arabic'],
            ['عصری مضامین — جماعت ششم', 'modern'],
        ];

        $classes = [];
        foreach ($classData as [$name, $type]) {
            $classes[] = MadrasaClass::create([
                'tenant_id' => $tenant->id,
                'name' => $name,
                'type' => $type,
                'session' => '2026',
                'is_active' => true,
                'is_demo' => true,
            ]);
        }

        // 2. Subjects per class
        $subjectMap = [
            'nazra' => [['قرآنِ کریم', 100, 40], ['تجوید', 50, 20]],
            'hifz' => [['حفظ', 100, 60], ['دہرائی', 100, 60], ['تجوید', 50, 25]],
            'tajweed' => [['قواعد تجوید', 100, 40], ['عملی تجوید', 100, 40]],
            'dars_e_nizami' => [
                ['قرآنِ کریم', 100, 40], ['حدیث', 100, 40], ['فقہ', 100, 40],
                ['عربی زبان', 100, 40], ['عقیدہ', 100, 40],
            ],
            'arabic' => [['نحو', 100, 40], ['صرف', 100, 40]],
            'modern' => [['اردو', 100, 40], ['انگریزی', 100, 40], ['ریاضی', 100, 40]],
        ];

        $subjectsByClass = [];
        foreach ($classes as $cls) {
            $subjects = $subjectMap[$cls->type] ?? $subjectMap['dars_e_nizami'];
            $subjectsByClass[$cls->id] = [];
            foreach ($subjects as [$sName, $total, $pass]) {
                $subjectsByClass[$cls->id][] = Subject::create([
                    'tenant_id' => $tenant->id,
                    'class_id' => $cls->id,
                    'name' => $sName,
                    'total_marks' => $total,
                    'passing_marks' => $pass,
                    'is_demo' => true,
                ]);
            }
        }

        // 3. Students (5–6 per class)
        $students = [];
        $roll = 9001; // high range to avoid collisions with real roll numbers
        $statuses = ['active', 'active', 'active', 'active', 'inactive'];

        foreach ($classes as $cls) {
            $count = random_int(5, 6);
            for ($i = 0; $i < $count; $i++) {
                $idx = ($roll - 9001) % count($this->maleNames);
                $students[] = Student::create([
                    'tenant_id' => $tenant->id,
                    'class_id' => $cls->id,
                    'name' => $this->maleNames[$idx],
                    'father_name' => $this->fatherNames[$idx % count($this->fatherNames)],
                    'roll_number' => 'D-'.sprintf('%04d', $roll),
                    'registration_number' => 'DEMO-2026-'.sprintf('%04d', $roll),
                    'gender' => 'male',
                    'status' => $statuses[array_rand($statuses)],
                    'admission_date' => Carbon::create(2024, random_int(1, 9), random_int(1, 28))->toDateString(),
                    'session' => '2026',
                    'phone' => '0300'.rand(1000000, 9999999),
                    'is_demo' => true,
                ]);
                $roll++;
            }
        }

        // 4. Exams
        $examsByClass = [];
        foreach ($classes as $cls) {
            $examsByClass[$cls->id] = Exam::create([
                'tenant_id' => $tenant->id,
                'class_id' => $cls->id,
                'title' => 'سالانہ امتحان 2026 (Demo)',
                'type' => in_array($cls->type, ['dars_e_nizami']) ? 'wifaq' : 'annual',
                'exam_date' => Carbon::create(2026, 2, 15)->toDateString(),
                'session' => '2026',
                'is_published' => true,
                'is_demo' => true,
            ]);
        }

        // 5. Results
        $activeStudents = collect($students)->where('status', 'active');
        foreach ($activeStudents as $student) {
            $exam = $examsByClass[$student->class_id] ?? null;
            $subjects = $subjectsByClass[$student->class_id] ?? [];
            if (! $exam || empty($subjects)) {
                continue;
            }
            foreach ($subjects as $subject) {
                $total = $subject->total_marks;
                $obtained = (int) round($total * (random_int(60, 100) / 100));
                $pct = ($obtained / $total) * 100;
                $grade = match (true) {
                    $pct >= 90 => 'A+',
                    $pct >= 80 => 'A',
                    $pct >= 70 => 'B',
                    $pct >= 60 => 'C',
                    default => 'D',
                };
                Result::create([
                    'tenant_id' => $tenant->id,
                    'exam_id' => $exam->id,
                    'student_id' => $student->id,
                    'subject_id' => $subject->id,
                    'marks_obtained' => $obtained,
                    'grade' => $grade,
                    'is_demo' => true,
                ]);
            }
        }

        // Result cards and positions need the totals, as for any published exam.
        foreach ($examsByClass as $exam) {
            app(ExamResultService::class)->recalculate($exam);
        }

        // 6. Attendance (last 30 days, skip Fridays)
        $today = Carbon::today();
        foreach ($activeStudents as $student) {
            for ($day = 29; $day >= 0; $day--) {
                $date = $today->copy()->subDays($day);
                if ($date->dayOfWeek === Carbon::FRIDAY) {
                    continue;
                }
                $rand = random_int(1, 10);
                $status = match (true) {
                    $rand <= 7 => 'present',
                    $rand === 8 => 'absent',
                    $rand === 9 => 'late',
                    default => 'excused',
                };
                Attendance::create([
                    'tenant_id' => $tenant->id,
                    'student_id' => $student->id,
                    'class_id' => $student->class_id,
                    'date' => $date->toDateString(),
                    'status' => $status,
                    'marked_by' => $actor->id,
                    'is_demo' => true,
                ]);
            }
        }

        // 7. Fees (last 3 months)
        $feeAmounts = [1500, 2000, 2500, 3000]; // whole rupees
        foreach ($activeStudents as $student) {
            for ($m = 2; $m >= 0; $m--) {
                $month = $today->copy()->subMonths($m)->format('Y-m');
                $isPaid = random_int(0, 1) === 1;
                $amount = $feeAmounts[array_rand($feeAmounts)];
                $dueDate = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();
                $bill = StudentFeeInvoice::create([
                    'student_id' => $student->id,
                    'branch_id' => $student->branch_id,
                    'invoice_number' => "DEMO-{$student->id}-{$month}",
                    'title' => 'ماہانہ فیس — '.Carbon::createFromFormat('Y-m', $month)->format('M Y').' (Demo)',
                    'subtotal' => $amount,
                    'total' => $amount,
                    'paid_amount' => $isPaid ? $amount : 0,
                    'status' => $isPaid ? 'paid' : 'pending',
                    'due_date' => $dueDate,
                    'billing_month' => $month,
                    'charge_key' => FeeLedger::monthKey($month),
                    'created_by' => $actor->id,
                    'created_by_name' => $actor->name,
                    'is_demo' => true,
                ]);
                if ($isPaid) {
                    StudentFeePayment::create([
                        'student_id' => $student->id,
                        'branch_id' => $student->branch_id,
                        'invoice_id' => $bill->id,
                        'receipt_number' => "DEMO-{$bill->id}",
                        'amount' => $amount,
                        'paid_at' => min($dueDate, $today->toDateString()),
                        'method' => 'cash',
                        'recorded_by' => $actor->id,
                        'recorded_by_name' => $actor->name,
                        'is_demo' => true,
                    ]);
                }
            }
        }

        // 8. Notices
        $noticeData = [
            ['سالانہ امتحان کا آغاز ۱۵ فروری سے (Demo)', 'exam', 5],
            ['ماہانہ فیس جمع کرانے کی آخری تاریخ (Demo)', 'fee', 10],
            ['نئے داخلوں کا اعلان — سیشن ۲۰۲۶ (Demo)', 'admission', 14],
            ['جمعۃ المبارک کی وجہ سے چھٹی (Demo)', 'holiday', 2],
            ['والدین کے ساتھ ملاقات — ۲۰ جنوری (Demo)', 'general', 1],
        ];
        foreach ($noticeData as [$title, $type, $daysAgo]) {
            Notice::create([
                'tenant_id' => $tenant->id,
                'title' => $title,
                'body' => 'یہ ایک ڈیمو اطلاع ہے۔ اصل استعمال کے لیے اسے حذف کریں۔',
                'type' => $type,
                'is_published' => true,
                'published_at' => $today->copy()->subDays($daysAgo)->toDateString(),
                'created_by' => $actor->id,
                'is_demo' => true,
            ]);
        }
    }

    private function deleteDemoData(Tenant $tenant): void
    {
        // Delete in dependency order (children before parents)
        Result::where('tenant_id', $tenant->id)->where('is_demo', true)->delete();
        Attendance::where('tenant_id', $tenant->id)->where('is_demo', true)->delete();
        // Only money rows made as demo go. One that was entered by hand stays,
        // and so do its bill and its student.
        $entered = StudentFeePayment::where('is_demo', false)->select('invoice_id')
            ->union(StudentFeeDiscount::select('invoice_id')->toBase());
        $demoBills = StudentFeeInvoice::where('is_demo', true)->whereNotIn('id', $entered)->pluck('id');
        StudentFeePayment::where('is_demo', true)->whereIn('invoice_id', $demoBills)->whereDoesntHave('reversals')->delete();
        StudentFeeInvoice::whereIn('id', $demoBills)->whereDoesntHave('payments')->delete();
        Fee::where('tenant_id', $tenant->id)->where('is_demo', true)->delete();
        Notice::where('tenant_id', $tenant->id)->where('is_demo', true)->delete();
        Exam::where('tenant_id', $tenant->id)->where('is_demo', true)->delete();

        // Students with soft-deletes: force delete
        Student::withTrashed()->where('tenant_id', $tenant->id)->where('is_demo', true)
            ->whereDoesntHave('feeInvoices')->whereDoesntHave('feeConcessions')
            ->whereDoesntHave('hostelStays')->whereDoesntHave('bookLoans')->whereDoesntHave('wifaqEntries')->forceDelete();

        Subject::where('tenant_id', $tenant->id)->where('is_demo', true)->delete();
        MadrasaClass::where('tenant_id', $tenant->id)->where('is_demo', true)
            ->whereNotIn('id', FeeStructure::query()->whereNotNull('class_id')->select('class_id'))->delete();
    }

    /** @return array<string, int|null> */
    private function emptyStatus(): array
    {
        return [
            'has_demo' => 0,
            'students' => 0,
            'classes' => 0,
            'subjects' => 0,
            'attendance' => 0,
            'fees' => 0,
            'exams' => 0,
            'results' => 0,
            'notices' => 0,
            'last_generated' => null,
        ];
    }
}
