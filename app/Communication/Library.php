<?php

namespace App\Communication;

final class Library
{
    public const SENDERS = [
        'careers' => ['Careers', 'careers@example.invalid', 'Configure and verify your own sender before use', 'Careers'],
        'internships' => [
            'Internships',
            'internships@example.invalid',
            'Configure and verify your own sender before use',
            'Internships',
        ],
        'credentials' => [
            'Credentials',
            'credentials@example.invalid',
            'Configure and verify your own sender before use',
            'Credentials',
        ],
        'verification' => [
            'Verification',
            'verification@example.invalid',
            'Configure and verify your own sender before use',
            'Verification',
        ],
        'founder' => [
            'Office of the Director',
            'founder@example.invalid',
            'Configure and verify your own sender before use',
            'Office of the Director',
        ],
    ];

    public const CATEGORIES = [
        'Recruitment' => 'careers',
        'Internships' => 'internships',
        'Credentials' => 'credentials',
        'Verification' => 'verification',
        'Employment' => 'careers',
    ];

    public const STATUSES = ['Pending Review', 'Under Verification', 'Verified', 'Unable to Verify', 'Rejected', 'Completed'];

    public const TYPES = ['Certificate', 'Internship', 'Employment', 'Background'];

    public const VARS = 'hr_name hr_designation recipient_name recipient_email designation department joining_date start_date end_date internship_duration certificate_id certificate_title issue_date verification_url offer_letter_url document_id company_name company_address founder_name sender_signature website_url holder_name interview_time interview_location task_name instructions';

    public const ROUTINES = ['received', 'onboarding', 'task', 'training', 'weekly', 'acceptance', 'intern_accept'];

    public const WORKFLOWS = [
        'Recruitment' => ['received', 'shortlisted', 'interview', 'selected', 'employment_offer', 'acceptance'],
        'Internships' => ['intern_offer', 'intern_accept', 'joining', 'onboarding', 'task', 'feedback', 'completion'],
        'Credentials' => ['issued', 'reissued', 'corrected', 'revoked'],
        'Verification' => ['more_info', 'verified', 'intern_verified', 'employment_verified', 'invalid', 'verify_revoked'],
    ];

    public const ISSUED = [
        'issued',
        'intern_issued',
        'experience_issued',
        'training_issued',
        'achievement_issued',
        'lor_issued',
        'reissued',
        'corrected',
        'revoked',
        'credential_link',
        'expired',
    ];

    public const PROOFS = ['verified', 'intern_verified', 'employment_verified', 'invalid', 'verify_revoked', 'more_info'];

    public const TABS = [
        'organization' => 'Organization',
        'branding' => 'Branding',
        'accounts' => 'Email Accounts',
        'smtp' => 'SMTP',
        'identities' => 'Sender Identities',
        'routing' => 'Email Routing',
        'templates' => 'Email Templates',
        'signatures' => 'Signatures',
        'notifications' => 'Notifications',
        'automation' => 'Automation',
        'security' => 'Security',
        'privacy' => 'Privacy',
        'documents' => 'Document Settings',
        'audit' => 'Audit Logs',
    ];

    public static function templates(): array
    {
        $items = [];
        $add = function ($category, $rows) use (&$items) {
            foreach ($rows as $code => [$name,$subject,$body]) {
                $sender = match ($code) {
                    'founder' => 'founder','experience_letter' => 'credentials',default => self::CATEGORIES[$category]
                };
                $body = "Hello {{recipient_name}},\n\n".$body;
                $items[] = compact('code', 'category', 'name', 'subject', 'body', 'sender');
            }
        };
        $add('Recruitment', [
            'received' => [
                'Application received',
                'We received your application',
                'Thank you for applying to {{company_name}}. We’ll contact you if we need more information or would like to arrange an interview.',
            ],
            'shortlisted' => [
                'Candidate shortlisted',
                'Next steps for your application',
                'We’ve shortlisted your application for {{designation}}. Please reply with your availability for an interview, including your time zone.',
            ],
            'interview' => [
                'Interview invitation',
                'Interview for {{designation}}',
                'We’d like to meet you on {{interview_time}}. Please join us at {{interview_location}}. Reply to confirm or suggest another time.',
            ],
            'reschedule' => [
                'Interview rescheduling',
                'New interview time for {{designation}}',
                'We need to rearrange your interview. Could you meet on {{interview_time}} at {{interview_location}}? Please reply so we can confirm.',
            ],
            'selected' => [
                'Candidate selected',
                'Your application for {{designation}}',
                'We’ve selected you for the next step for {{designation}}. We’ll send a separate written offer with the terms for your review.',
            ],
            'rejected' => [
                'Candidate rejected',
                'An update on your application',
                'Thank you for the time you spent applying. We won’t be moving forward with your application for this opening. We wish you well in your search.',
            ],
            'documents' => [
                'Document request',
                'Documents for your application',
                'Please review these instructions before submitting the requested documents. {{instructions}} Please use the designated secure channel for sensitive records.',
            ],
            'opportunity' => [
                'Internship opportunity',
                'Internship opportunity at {{company_name}}',
                'Would you be interested in a conversation about the {{designation}} internship? Please reply if you’d like to hear more about the work involved.',
            ],
            'employment_offer' => [
                'Employment offer',
                'Your offer for {{designation}}',
                'Please review the attached offer {{document_id}}, including the compensation, dates and acceptance terms. Reply with any questions before you sign.',
            ],
            'acceptance' => [
                'Offer acceptance confirmation',
                'We received your acceptance',
                'Thank you for returning your acceptance. Please keep a copy for your records. We’ll follow up with joining instructions.',
            ],
        ]);
        $add('Internships', [
            'intern_offer' => [
                'Internship offer letter',
                'Your internship offer from {{company_name}}',
                'We’re pleased to offer you the role of {{designation}}. Please review the attached offer {{document_id}} and follow the acceptance instructions in the letter.',
            ],
            'intern_accept' => [
                'Internship acceptance confirmation',
                'Your internship acceptance',
                'We’ve recorded your acceptance. Please keep a copy of the signed offer and reply if your availability changes.',
            ],
            'onboarding' => [
                'Welcome and onboarding',
                'Welcome to {{company_name}}',
                'Welcome to your internship as {{designation}}. Your start date is {{joining_date}}. Please reply if you need help accessing your onboarding materials.',
            ],
            'joining' => [
                'Joining instructions',
                'Joining {{company_name}} on {{joining_date}}',
                'Before your first day, please review the following instructions. {{instructions}}',
            ],
            'task' => [
                'Internship task assignment',
                'Your next assignment',
                'Your next assignment is {{task_name}}. Please confirm you have the access you need and flag any blockers before starting.',
            ],
            'training' => [
                'Training instructions',
                'Training for your internship',
                'Please follow these training instructions and share any questions with your supervisor. {{instructions}}',
            ],
            'weekly' => [
                'Weekly progress review',
                'Your weekly progress update',
                'Please send a short update covering completed work, current blockers and your next priority. Include any feedback you need from us.',
            ],
            'feedback' => [
                'Performance feedback',
                'Feedback on your internship',
                'We’d like to share feedback on your recent work. {{instructions}} Please reply if you’d like to discuss any of these points.',
            ],
            'extension' => [
                'Internship extension',
                'Proposed internship extension',
                'We’d like to discuss extending your internship. {{instructions}} Please review the proposal and let us know whether these dates work for you.',
            ],
            'completion' => [
                'Internship completion',
                'Completing your internship',
                'Thank you for your contributions as {{designation}} from {{start_date}} to {{end_date}}. We wish you continued success in your future work.',
            ],
            'termination' => [
                'Internship termination',
                'Important information about your internship',
                'Your internship will end on {{end_date}}. Please review these next steps and contact us if you need clarification. {{instructions}}',
            ],
        ]);
        $add('Credentials', [
            'issued' => [
                'Certificate issued',
                'Your {{certificate_title}}',
                'Your certificate is ready. Check the name and dates below and contact us if a correction is needed.',
            ],
            'intern_issued' => [
                'Internship certificate issued',
                'Your internship certificate',
                'Thank you for completing your internship. Here is your approved certificate. You can share the verification link with an employer.',
            ],
            'experience_issued' => [
                'Experience certificate issued',
                'Your experience certificate',
                'Your experience certificate is ready. Please review the recorded role and dates before sharing it.',
            ],
            'training_issued' => [
                'Training certificate issued',
                'Your training certificate',
                'Your training certificate is ready. Please check the details below and keep the verification link for your records.',
            ],
            'achievement_issued' => [
                'Achievement certificate issued',
                'Your achievement certificate',
                'Congratulations on your achievement. You can view the official certificate using the link below.',
            ],
            'lor_issued' => [
                'Letter of recommendation issued',
                'Your letter of recommendation',
                'Your approved letter of recommendation is available below. Share its verification link only with your intended recipient.',
            ],
            'reissued' => [
                'Certificate reissued',
                'Replacement for {{certificate_id}}',
                'We’ve issued a replacement. Please use this version and the updated verification link in place of the earlier copy.',
            ],
            'corrected' => [
                'Certificate corrected',
                'Correction to {{certificate_id}}',
                'Please check the corrected details below and replace any earlier copies with this version.',
            ],
            'revoked' => [
                'Certificate revoked',
                'Status change for {{certificate_id}}',
                'This credential has been revoked. Please stop using the certificate and contact us if you believe this is an error.',
            ],
            'expired' => [
                'Certificate expired',
                'Expiry of {{certificate_id}}',
                'This credential has expired. Its current status is available on the verification page.',
            ],
            'credential_link' => [
                'Verification instructions',
                'Verify your certificate',
                'Share the link below so the person reviewing your credential can check its current status.',
            ],
        ]);
        $add('Verification', [
            'verified' => [
                'Successful certificate verification',
                'Credential verification response',
                'We have confirmed the current issuance of {{certificate_title}} for {{holder_name}}. You can check the status of {{certificate_id}} at {{verification_url}}.',
            ],
            'intern_verified' => [
                'Internship verification',
                'Internship verification response',
                'We confirm the approved internship credential for {{holder_name}}. The official record is available at {{verification_url}}.',
            ],
            'employment_verified' => [
                'Employment verification',
                'Employment verification response',
                'With authorization to respond, we confirm the approved employment credential for {{holder_name}}. Please refer to {{verification_url}} for its published details.',
            ],
            'invalid' => [
                'Invalid certificate ID',
                'Unable to verify the supplied reference',
                'We could not match the supplied certificate ID to an issued credential. Please check the original document and submit the exact reference again.',
            ],
            'verify_revoked' => [
                'Revoked certificate',
                'Credential status response',
                'The supplied credential {{certificate_id}} is revoked. It cannot be used as a valid certificate.',
            ],
            'more_info' => [
                'Additional information required',
                'Information needed for your request',
                'We need additional information before we can respond. {{instructions}} Please use the agreed secure channel.',
            ],
        ]);
        $add('Employment', [
            'employment' => [
                'Employment correspondence',
                'Regarding your role at {{company_name}}',
                'Please review the following information about your role. {{instructions}}',
            ],
            'experience_letter' => [
                'Experience letter',
                'Your experience letter',
                'Please find your experience letter {{document_id}} attached. Contact us if the recorded dates or designation need correction.',
            ],
            'founder' => [
                'Founder approval',
                'Decision from {{founder_name}}',
                'I have reviewed your request. {{instructions}}',
            ],
        ]);

        return $items;
    }
}
