<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Mail\ProfessionalApproved;
use App\Models\ExpertCategory;
use App\Models\Professional;
use App\Models\Profile;
use App\Support\EmailBranding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * Local-only browser previews for outbound email templates.
 */
class EmailTemplatePreviewController extends Controller
{
    public function __construct()
    {
        abort_unless(app()->environment('local'), 404);
    }

    public function index()
    {
        $templates = collect($this->definitions())
            ->map(fn (array $def, string $slug) => [
                'slug' => $slug,
                'label' => $def['label'],
                'subject' => $def['subject'] ?? null,
            ])
            ->values();

        return response()->view('dev.email-previews.index', [
            'templates' => $templates,
            'brand' => EmailBranding::name(),
        ]);
    }

    public function show(string $slug)
    {
        $def = $this->definitions()[$slug] ?? null;
        if ($def === null) {
            abort(404);
        }

        return view($def['view'], $def['data']());
    }

    public function captureLog(Request $request)
    {
        $request->validate(['slug' => 'nullable|string']);
        $previousMailer = config('mail.default');
        config(['mail.default' => 'log']);

        $recipient = 'local-preview@'.Str::slug(EmailBranding::name()).'.test';
        $captured = [];

        $definitions = $this->definitions();
        if ($slug = $request->query('slug')) {
            if (! isset($definitions[$slug])) {
                abort(404);
            }
            $definitions = [$slug => $definitions[$slug]];
        }

        foreach ($definitions as $slug => $def) {
            if (isset($def['mailable'])) {
                Mail::mailer('log')->to($recipient)->send($def['mailable']());
                $captured[] = $slug.': '.($def['subject'] ?? '(mailable)');
                continue;
            }

            $html = View::make($def['view'], $def['data']())->render();
            $subjectLine = $def['subject'] ?? EmailBranding::subject($def['label']);
            Mail::mailer('log')->html($html, function ($message) use ($recipient, $subjectLine) {
                $message->to($recipient)->subject($subjectLine);
            });
            $captured[] = $slug.': '.$subjectLine;
        }

        config(['mail.default' => $previousMailer]);

        return response()->view('dev.email-previews.capture', [
            'captured' => $captured,
            'logPath' => storage_path('logs/laravel.log'),
        ]);
    }

    /**
     * @return array<string, array{label: string, view?: string, data?: callable, mailable?: callable, subject?: string}>
     */
    private function definitions(): array
    {
        $samplePayment = [
            'booking_type' => 'appointment',
            'service_name' => 'Career coaching',
            'plan_type' => 'single_session',
            'amount' => 250000,
            'reference_id' => 'preview-ref-001',
            'error_description' => 'Card declined (preview)',
        ];
        $sampleUser = ['name' => 'Preview Customer', 'email' => 'customer.preview@example.test'];

        $booking = (object) [
            'id' => 9001,
            'customer_name' => 'Preview Customer',
            'service_name' => 'Career coaching',
            'plan_type' => 'single_session',
            'total_amount' => 2500,
            'amount' => 2500,
            'payment_status' => 'paid',
            'payment_id' => 'preview-txn-001',
            'created_at' => now(),
        ];
        $professional = (object) ['name' => 'Dr. Preview Expert'];
        $bookingTimeDates = collect([
            (object) [
                'date' => now()->addDays(3)->toDateString(),
                'time_slot' => '10:00 AM – 11:00 AM',
                'meeting_link' => 'https://meet.jit.si/yuktione-preview-room',
            ],
        ]);
        $timedate = $bookingTimeDates->first();
        $event = (object) [
            'heading' => 'Mindfulness Workshop',
            'date' => now()->addDays(7)->toDateString(),
            'type' => 'offline',
            'city' => 'Bengaluru',
            'image' => null,
        ];

        return [
            'admin-notification' => [
                'label' => 'Admin notification',
                'subject' => EmailBranding::subject('Account verification completed'),
                'view' => 'emails.admin-notification',
                'data' => fn () => [
                    'recipientName' => 'Preview Recipient',
                    'messageContent' => 'Sample administration message for local preview.',
                    'subject' => 'Account verification completed',
                ],
            ],
            'otp-verification' => [
                'label' => 'OTP / registration',
                'subject' => EmailBranding::subject('Verification code'),
                'view' => 'emails.otp-verification',
                'data' => fn () => ['otp' => '834291', 'customerName' => 'Preview Customer'],
            ],
            'password-reset-customer' => [
                'label' => 'Password reset (customer)',
                'subject' => EmailBranding::subject('Password reset'),
                'view' => 'emails.password-reset',
                'data' => fn () => [
                    'brand' => EmailBranding::name(),
                    'logoUrl' => EmailBranding::logoUrl(),
                    'intro' => 'We received a request to reset your account password.',
                    'actionText' => 'Reset Password',
                    'actionUrl' => url('/password/reset/preview-token'),
                    'expireText' => 'This link expires in 60 minutes.',
                    'outro' => 'If you did not request a password reset, you can safely ignore this email.',
                ],
            ],
            'welcome' => [
                'label' => 'Welcome',
                'view' => 'emails.welcome',
                'data' => fn () => ['name' => 'Preview Customer'],
            ],
            'approved' => [
                'label' => 'Professional approved (view)',
                'subject' => EmailBranding::subject('Your career coaching profile is approved — complete your profile to go live'),
                'view' => 'emails.approved',
                'data' => fn () => [
                    'firstName' => 'Preview',
                    'profileTitle' => 'Career coaching',
                    'category' => 'Career & Education',
                ],
            ],
            'professional-approved-mailable' => [
                'label' => 'Professional approved (mailable)',
                'subject' => EmailBranding::subject('Your Career coaching profile is approved — complete your profile to go live'),
                'mailable' => fn () => new ProfessionalApproved($this->sampleProfessionalForPreview()),
            ],
            'professional-rejected' => [
                'label' => 'Professional rejected',
                'subject' => EmailBranding::subject('Professional application update'),
                'view' => 'emails.professional_rejected',
                'data' => fn () => ['professional' => (object) ['name' => 'Preview Expert'], 'reason' => 'Sample rejection reason for preview.'],
            ],
            'professional-deactivated' => [
                'label' => 'Professional deactivated',
                'subject' => EmailBranding::subject('Professional account deactivated'),
                'view' => 'emails.professional-deactivated',
                'data' => fn () => ['professional' => (object) ['name' => 'Preview Expert']],
            ],
            'booking-summary' => [
                'label' => 'Booking confirmation',
                'subject' => EmailBranding::bookingSummarySubject('customer'),
                'view' => 'emails.booking-summary',
                'data' => fn () => [
                    'booking' => $booking,
                    'professional' => $professional,
                    'bookingTimeDates' => $bookingTimeDates,
                    'emailType' => 'customer',
                ],
            ],
            'event-booking-summary' => [
                'label' => 'Event booking',
                'subject' => EmailBranding::eventBookingSummarySubject('customer'),
                'view' => 'emails.event-booking-summary',
                'data' => fn () => [
                    'bookingDetails' => [
                        'user_name' => 'Preview Customer',
                        'persons' => 2,
                        'total_price' => 1500,
                        'payment_id' => 'preview-evt-txn-001',
                        'created_at' => now()->toDateTimeString(),
                    ],
                    'event' => $event,
                    'emailType' => 'customer',
                ],
            ],
            'payment-received' => [
                'label' => 'Payment received',
                'subject' => EmailBranding::subject('Payment received'),
                'view' => 'emails.payment-received',
                'data' => fn () => [],
            ],
            'payment-failure' => [
                'label' => 'Payment failure',
                'subject' => EmailBranding::paymentFailureSubject('customer'),
                'view' => 'emails.payment-failure',
                'data' => fn () => [
                    'paymentData' => $samplePayment,
                    'userDetails' => $sampleUser,
                    'recipientType' => 'customer',
                    'isAppointment' => true,
                    'isEvent' => false,
                ],
            ],
            'meeting-link' => [
                'label' => 'Meeting link',
                'subject' => EmailBranding::subject('Your meeting link'),
                'view' => 'emails.meeting-link',
                'data' => fn () => [
                    'booking' => $booking,
                    'timedate' => $timedate,
                    'meetingLink' => $timedate->meeting_link,
                    'recipientType' => 'customer',
                ],
            ],
            'meeting-reminder' => [
                'label' => 'Meeting reminder',
                'subject' => EmailBranding::subject('Meeting reminder (soon)'),
                'view' => 'emails.meeting-reminder',
                'data' => fn () => [
                    'booking' => $booking,
                    'timedate' => $timedate,
                    'recipientType' => 'customer',
                    'offsetMinutes' => 60,
                ],
            ],
            're-requested-approved-customer' => [
                'label' => 'Re-requested service approved (customer)',
                'view' => 'emails.re-requested-service-approved-customer',
                'data' => fn () => ['reRequestedService' => $this->sampleReRequestedService()],
            ],
            're-requested-approved-professional' => [
                'label' => 'Re-requested service approved (professional)',
                'view' => 'emails.re-requested-service-approved-professional',
                'data' => fn () => ['reRequestedService' => $this->sampleReRequestedService()],
            ],
            're-requested-rejected-customer' => [
                'label' => 'Re-requested service declined (customer)',
                'view' => 'emails.re-requested-service-rejected-customer',
                'data' => fn () => ['reRequestedService' => $this->sampleReRequestedService(rejected: true)],
            ],
            're-requested-rejected-professional' => [
                'label' => 'Re-requested service declined (professional)',
                'view' => 'emails.re-requested-service-rejected-professional',
                'data' => fn () => ['reRequestedService' => $this->sampleReRequestedService(rejected: true)],
            ],
            'error-notification' => [
                'label' => 'Error notification',
                'view' => 'emails.error-notification',
                'data' => fn () => ['message' => 'Sample system notification for preview.'],
            ],
        ];
    }

    private function sampleProfessionalForPreview(): Professional
    {
        $professional = new Professional(['name' => 'Preview Expert']);
        $profile = new Profile(['specialization' => 'Career coaching']);
        $category = new ExpertCategory(['name' => 'Career & Education']);
        $profile->setRelation('expertCategory', $category);
        $professional->setRelation('profile', $profile);

        return $professional;
    }

    private function sampleReRequestedService(bool $rejected = false): object
    {
        return (object) [
            'id' => 88001,
            'service_name' => 'Follow-up session',
            'reason' => 'Customer requested an extra session',
            'admin_notes' => $rejected ? 'Not covered under current plan (preview).' : 'Approved for billing (preview).',
            'final_price' => 1500,
            'gst_amount' => 270,
            'total_amount' => 1770,
            'original_price' => 1500,
            'admin_modified_price' => null,
            'customer' => (object) ['name' => 'Preview Customer'],
            'professional' => (object) ['name' => 'Dr. Preview Expert'],
        ];
    }
}