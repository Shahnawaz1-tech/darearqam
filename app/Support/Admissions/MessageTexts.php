<?php

namespace App\Support\Admissions;

/**
 * What a madrasa sends to families about an application, until it writes its
 * own words. Every text names the madrasa, because one WhatsApp number may
 * serve several of them.
 */
final class MessageTexts
{
    public const EVENTS = ['submitted', 'correction_requested', 'assessment_scheduled', 'interview_scheduled', 'approved', 'rejected', 'confirmed', 'fee_due'];

    /** Words in braces that are filled in for every message. */
    public const WORDS = ['madrasa', 'student', 'father', 'number', 'message', 'date', 'time', 'place', 'amount', 'link'];

    /** @var array<string, array{en: string, ur: string, ar: string}> */
    private const DEFAULTS = [
        'submitted' => [
            'en' => 'Assalamu alaikum. {madrasa} has received the admission application of {student}. Application number: {number}. Keep this number to check the application: {link}',
            'ur' => 'السلام علیکم۔ {madrasa} کو {student} کی درخواستِ داخلہ مل گئی ہے۔ درخواست نمبر: {number}۔ یہ نمبر سنبھال کر رکھیں، اسی سے درخواست دیکھی جا سکتی ہے: {link}',
            'ar' => 'السلام عليكم. استلمت {madrasa} طلب التحاق {student}. رقم الطلب: {number}. احتفظوا بهذا الرقم لمتابعة الطلب: {link}',
        ],
        'correction_requested' => [
            'en' => 'Assalamu alaikum. {madrasa} needs something for the application of {student} ({number}). {message} See it here: {link}',
            'ur' => 'السلام علیکم۔ {madrasa} کو {student} کی درخواست ({number}) کے لیے کچھ درکار ہے۔ {message} تفصیل یہاں دیکھیں: {link}',
            'ar' => 'السلام عليكم. تحتاج {madrasa} إلى شيء يخص طلب {student} ({number}). {message} التفاصيل هنا: {link}',
        ],
        'assessment_scheduled' => [
            'en' => 'Assalamu alaikum. {madrasa}: the admission test of {student} ({number}) is on {date} {time}. {place} {message}',
            'ur' => 'السلام علیکم۔ {madrasa}: {student} ({number}) کا داخلہ امتحان {date} {time} کو ہے۔ {place} {message}',
            'ar' => 'السلام عليكم. {madrasa}: موعد اختبار القبول للطالب {student} ({number}) يوم {date} {time}. {place} {message}',
        ],
        'interview_scheduled' => [
            'en' => 'Assalamu alaikum. {madrasa}: the admission interview of {student} ({number}) is on {date} {time}. {place} Please come together with a parent or guardian. {message}',
            'ur' => 'السلام علیکم۔ {madrasa}: {student} ({number}) کا داخلہ انٹرویو {date} {time} کو ہے۔ {place} والد یا سرپرست ساتھ تشریف لائیں۔ {message}',
            'ar' => 'السلام عليكم. {madrasa}: موعد مقابلة القبول للطالب {student} ({number}) يوم {date} {time}. {place} نرجو حضور أحد الوالدين أو ولي الأمر. {message}',
        ],
        'approved' => [
            'en' => 'Assalamu alaikum. {madrasa} has accepted the application of {student} ({number}). Please visit the madrasa with the original papers to finish the admission.',
            'ur' => 'السلام علیکم۔ {madrasa} نے {student} کی درخواست ({number}) منظور کر لی ہے۔ داخلہ مکمل کرنے کے لیے اصل کاغذات کے ساتھ مدرسہ تشریف لائیں۔',
            'ar' => 'السلام عليكم. قبلت {madrasa} طلب {student} ({number}). نرجو زيارة المدرسة مع الوثائق الأصلية لإتمام الالتحاق.',
        ],
        'rejected' => [
            'en' => 'Assalamu alaikum. {madrasa} could not accept the application of {student} ({number}). {message}',
            'ur' => 'السلام علیکم۔ {madrasa} {student} کی درخواست ({number}) منظور نہیں کر سکا۔ {message}',
            'ar' => 'السلام عليكم. لم تتمكن {madrasa} من قبول طلب {student} ({number}). {message}',
        ],
        'confirmed' => [
            'en' => 'Assalamu alaikum. The admission of {student} at {madrasa} is complete. May Allah bless their learning.',
            'ur' => 'السلام علیکم۔ {madrasa} میں {student} کا داخلہ مکمل ہو گیا ہے۔ اللہ تعالیٰ علم میں برکت عطا فرمائے۔',
            'ar' => 'السلام عليكم. اكتمل التحاق {student} بـ{madrasa}. نسأل الله أن يبارك في علمه.',
        ],
        'fee_due' => [
            'en' => 'Assalamu alaikum. {madrasa}: the first fee of {student} is Rs {amount}, due on {date}.',
            'ur' => 'السلام علیکم۔ {madrasa}: {student} کی پہلی فیس {amount} روپے ہے، آخری تاریخ {date}۔',
            'ar' => 'السلام عليكم. {madrasa}: الرسوم الأولى للطالب {student} هي {amount} روبية، وآخر موعد للدفع {date}.',
        ],
    ];

    /** @return array{en: string, ur: string, ar: string} */
    public static function defaults(string $event): array
    {
        return self::DEFAULTS[$event];
    }

    /** @param  array<string, string|null>  $words */
    public static function fill(string $text, array $words): string
    {
        $pairs = [];
        foreach (self::WORDS as $word) {
            $pairs['{'.$word.'}'] = trim((string) ($words[$word] ?? ''));
        }
        // An empty word leaves no hole, and WhatsApp templates take no line breaks.
        $filled = (string) preg_replace('/\s+/u', ' ', strtr($text, $pairs));

        return trim((string) preg_replace('/\s+([.,:،۔])/u', '$1', $filled));
    }
}
