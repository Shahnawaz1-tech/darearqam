import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, UserRound } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { index as studentsIndex } from '@/actions/App/Http/Controllers/Admin/StudentController';

type Props = Record<string, unknown> & {
    student: {
        id: number;
        name: string;
        admission_number: string | null;
        roll_number: string | null;
        father_name: string | null;
        status: string;
        academic_year: string | null;
        class: string | null;
    };
    guardians: { name: string; relationship: string; phone: string | null }[];
};

export default function StudentReadonlyProfile({ student, guardians }: Props) {
    const details = [
        ['Admission number', student.admission_number],
        ['Roll number', student.roll_number],
        ['Father name', student.father_name],
        ['Class', student.class],
        ['Academic year', student.academic_year],
        ['Status', student.status],
    ];

    return (
        <>
            <Head title={`${student.name} · Student`} />
            <main className="mx-auto w-full max-w-5xl space-y-6 p-4 sm:p-6">
                <Link
                    href={studentsIndex['/admin/students'].url()}
                    className="inline-flex items-center gap-2 text-sm font-medium text-foreground-tertiary hover:text-foreground"
                >
                    <ArrowLeft className="size-4" /> Back to students
                </Link>
                <header className="flex items-center gap-4">
                    <div className="flex size-12 items-center justify-center rounded-2xl bg-success-soft text-success-ink">
                        <UserRound className="size-6" />
                    </div>
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {student.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Read-only student record
                        </p>
                    </div>
                </header>
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Student details</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            {details.map(([label, value]) => (
                                <div key={label} className="min-w-0">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        {label}
                                    </p>
                                    <p className="mt-1 text-sm font-medium break-words">
                                        {value || '—'}
                                    </p>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>Guardians</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {guardians.length ? (
                                guardians.map((guardian, index) => (
                                    <div
                                        key={`${guardian.name}-${index}`}
                                        className="rounded-lg border p-3"
                                    >
                                        <p className="font-medium">
                                            {guardian.name}
                                        </p>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {guardian.relationship}
                                            {guardian.phone
                                                ? ` · ${guardian.phone}`
                                                : ''}
                                        </p>
                                    </div>
                                ))
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No guardian details recorded.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </main>
        </>
    );
}
