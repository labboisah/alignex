<?php

return [
    'schema_version' => 1,
    'product_code' => env('KERNELBRIDGE_PRODUCT_CODE', 'ALIGNEX'),
    'catalog_revision' => (int) env('ALIGNEX_ENTITLEMENT_CATALOG_REVISION', 1),
    'module_groups' => [
        'core-delivery' => ['exam-delivery', 'question-management', 'candidate-management'],
        'center-operations' => ['center-operations', 'proctoring'],
        'organization-operations' => ['staff-management'],
        'results-and-insights' => ['results-and-reporting'],
        'integrations-and-communications' => ['integrations', 'notifications'],
        'customer-experience' => ['branding-and-support'],
    ],
    'modules' => [
        'exam-delivery' => [
            'description' => 'Configure traditional and adaptive exams and deliver them online.',
            'features' => [
                'online_delivery' => 'Deliver scheduled exams to candidates through AlignEx online exam sessions.',
                'traditional_cbt' => 'Create and deliver traditional computer-based tests.',
                'adaptive_exam' => 'Create and deliver adaptive assessments.',
                'official_live_exam_allowed' => 'Permit official live exams under this subscription.',
            ],
        ],
        'question-management' => [
            'description' => 'Author, organize, and import examination questions.',
            'features' => [
                'question_import' => 'Import questions into AlignEx question banks.',
                'offline_question_authoring' => 'Author questions for approved offline workflows.',
            ],
        ],
        'candidate-management' => [
            'description' => 'Register, import, and manage candidates for examinations.',
            'features' => [
                'candidate_import' => 'Import candidate records into AlignEx.',
            ],
        ],
        'center-operations' => [
            'description' => 'Operate offline centers, local exam delivery, and center assignments.',
            'features' => [
                'offline_delivery' => 'Deliver exams through an activated offline center server.',
                'offline_activation' => 'Activate eligible offline center servers.',
                'multi_center' => 'Manage exam delivery across multiple centers.',
                'exam_package_import' => 'Import exam packages into an offline delivery environment.',
                'result_package_export' => 'Export completed result packages from offline delivery.',
            ],
        ],
        'proctoring' => [
            'description' => 'Monitor candidate activity and apply configured exam supervision.',
            'features' => [
                'webcam_proctoring' => 'Use webcam-based supervision during supported exam sessions.',
            ],
        ],
        'staff-management' => [
            'description' => 'Manage examination staff and their operational responsibilities.',
            'features' => [
                'teacher_management' => 'Manage teacher accounts and exam-related access.',
                'facilitator_management' => 'Manage facilitator accounts and assigned responsibilities.',
            ],
        ],
        'results-and-reporting' => [
            'description' => 'Review, export, synchronize, and analyze examination results.',
            'features' => [
                'csv_export' => 'Export result data as CSV files.',
                'pdf_export' => 'Export result summaries as PDF files.',
                'certificate_generation' => 'Generate certificates for eligible candidates.',
                'result_sync' => 'Synchronize result data with authorized integrations.',
                'custom_reports' => 'Access configured custom examination reports.',
                'advanced_analytics' => 'Access advanced examination analytics.',
            ],
        ],
        'integrations' => [
            'description' => 'Connect AlignEx to external client applications and services.',
            'features' => [
                'api_integration' => 'Use supported external API integrations.',
            ],
        ],
        'notifications' => [
            'description' => 'Send operational notifications using configured channels.',
            'features' => [
                'email_notifications' => 'Send supported notifications by email.',
                'sms_notifications' => 'Send supported notifications by SMS.',
            ],
        ],
        'branding-and-support' => [
            'description' => 'Configure customer-facing branding and support entitlements.',
            'features' => [
                'custom_branding' => 'Customize supported AlignEx branding elements.',
                'priority_support' => 'Receive priority support under the subscription.',
                'dedicated_support' => 'Receive dedicated support under the subscription.',
                'demo_watermark' => 'Apply a demo watermark to supported interfaces.',
            ],
        ],
    ],
    'module_capabilities' => [
        'exam-delivery' => 'alignex.module.exam-delivery',
        'question-management' => 'alignex.module.question-management',
        'candidate-management' => 'alignex.module.candidate-management',
        'center-operations' => 'alignex.module.center-operations',
        'proctoring' => 'alignex.module.proctoring',
        'staff-management' => 'alignex.module.staff-management',
        'results-and-reporting' => 'alignex.module.results-and-reporting',
        'integrations' => 'alignex.module.integrations',
        'notifications' => 'alignex.module.notifications',
        'branding-and-support' => 'alignex.module.branding-and-support',
    ],
    'feature_capabilities' => [
        'online_delivery' => 'alignex.feature.exam-delivery.online-delivery',
        'traditional_cbt' => 'alignex.feature.exam-delivery.traditional-cbt',
        'adaptive_exam' => 'alignex.feature.exam-delivery.adaptive-exam',
        'official_live_exam_allowed' => 'alignex.feature.exam-delivery.official-live-exam-allowed',
        'question_import' => 'alignex.feature.question-management.question-import',
        'offline_question_authoring' => 'alignex.feature.question-management.offline-question-authoring',
        'candidate_import' => 'alignex.feature.candidate-management.candidate-import',
        'offline_delivery' => 'alignex.feature.center-operations.offline-delivery',
        'offline_activation' => 'alignex.feature.center-operations.offline-activation',
        'multi_center' => 'alignex.feature.center-operations.multi-center',
        'exam_package_import' => 'alignex.feature.center-operations.exam-package-import',
        'result_package_export' => 'alignex.feature.center-operations.result-package-export',
        'webcam_proctoring' => 'alignex.feature.proctoring.webcam-proctoring',
        'teacher_management' => 'alignex.feature.staff-management.teacher-management',
        'facilitator_management' => 'alignex.feature.staff-management.facilitator-management',
        'csv_export' => 'alignex.feature.results-and-reporting.csv-export',
        'pdf_export' => 'alignex.feature.results-and-reporting.pdf-export',
        'certificate_generation' => 'alignex.feature.results-and-reporting.certificate-generation',
        'result_sync' => 'alignex.feature.results-and-reporting.result-sync',
        'custom_reports' => 'alignex.feature.results-and-reporting.custom-reports',
        'advanced_analytics' => 'alignex.feature.results-and-reporting.advanced-analytics',
        'api_integration' => 'alignex.feature.integrations.api-integration',
        'email_notifications' => 'alignex.feature.notifications.email-notifications',
        'sms_notifications' => 'alignex.feature.notifications.sms-notifications',
        'custom_branding' => 'alignex.feature.branding-and-support.custom-branding',
        'priority_support' => 'alignex.feature.branding-and-support.priority-support',
        'dedicated_support' => 'alignex.feature.branding-and-support.dedicated-support',
        'demo_watermark' => 'alignex.feature.branding-and-support.demo-watermark',
    ],
    'limit_capabilities' => [
        'alignex.limit.max_server' => [
            'unit' => 'server_installations',
            'scope' => 'subscription',
            'description' => 'Maximum offline center server installations allowed for one subscription.',
        ],
        'alignex.limit.max_exams' => [
            'unit' => 'exams',
            'scope' => 'organization',
            'description' => 'Maximum exams the organization may create.',
            'period' => [
                'unit' => 'month',
                'reset' => 'calendar',
                'time_zone' => config('app.timezone', 'UTC'),
            ],
        ],
        'alignex.limit.max_candidates' => [
            'unit' => 'candidates',
            'scope' => 'organization',
            'description' => 'Maximum candidates the organization may create each calendar month.',
            'period' => [
                'unit' => 'month',
                'reset' => 'calendar',
                'time_zone' => config('app.timezone', 'UTC'),
            ],
        ],
        'alignex.limit.max_exam_candidate' => [
            'unit' => 'candidates',
            'scope' => 'exam',
            'description' => 'Maximum candidates assignable to one exam.',
        ],
        'alignex.limit.max_banks' => [
            'unit' => 'question_banks',
            'scope' => 'organization',
            'description' => 'Maximum question banks the organization may create.',
            'period' => [
                'unit' => 'month',
                'reset' => 'calendar',
                'time_zone' => config('app.timezone', 'UTC'),
            ],
        ],
        'alignex.limit.max_bank_questions' => [
            'unit' => 'questions',
            'scope' => 'question_bank',
            'description' => 'Maximum questions assignable to one question bank.',
            'period' => [
                'unit' => 'month',
                'reset' => 'calendar',
                'time_zone' => config('app.timezone', 'UTC'),
            ],
        ],
        'alignex.limit.max_subjects' => [
            'unit' => 'subjects',
            'scope' => 'organization',
            'description' => 'Maximum subjects the organization may create.',
        ],
        'alignex.limit.max_courses' => [
            'unit' => 'courses',
            'scope' => 'organization',
            'description' => 'Maximum courses the organization may create.',
        ],
        'alignex.limit.max_department' => [
            'unit' => 'departments',
            'scope' => 'organization',
            'description' => 'Maximum departments the organization may create.',
        ],
        'alignex.limit.max_facilitator' => [
            'unit' => 'facilitators',
            'scope' => 'organization',
            'description' => 'Maximum facilitator accounts the organization may create.',
        ],
        'alignex.limit.max_teachers' => [
            'unit' => 'teachers',
            'scope' => 'organization',
            'description' => 'Maximum teacher accounts the organization may create.',
        ],
    ],
];
