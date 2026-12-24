<?php

namespace App\Http\Middleware;

use App\Models\Department;
use App\Models\Exam;
use App\Models\User;
use App\Services\CurrentContextService;
use App\Services\ExamSetupGuideService;
use App\Services\PlanFeatureService;
use App\Support\AccessControl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $contextService = app(CurrentContextService::class);
        $planFeatures = app(PlanFeatureService::class);
        $currentContext = $user ? $contextService->current($user) : null;
        $availableContexts = $user ? $contextService->available($user)->values()->all() : [];

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'role_label' => $this->roleLabelFor($user),
                    'organization_id' => $user->organization_id,
                    'institution_id' => $user->institution_id,
                    'center_id' => $user->center_id,
                    'school_id' => $user->school_id,
                    'secondary_school_id' => $user->secondary_school_id,
                    'professional_school_id' => $user->professional_school_id,
                    'cbt_center_id' => $user->cbt_center_id,
                ] : null,
                'role' => $user ? [
                    'name' => $user->role,
                    'label' => $this->roleLabelFor($user),
                ] : null,
                'permissions' => $user ? $this->permissionsFor($user) : [],
                'plan' => $user ? $planFeatures->planSummaryForUser($user) : null,
                'plan_features' => $user ? $planFeatures->featuresForUser($user) : [],
                'current_context' => $currentContext,
                'available_contexts' => $availableContexts,
                'navigation' => $user ? $this->navigationFor($user, $currentContext) : [],
                'setup_guide' => $user ? app(ExamSetupGuideService::class)->forUser($user, $currentContext) : null,
            ],
            'current_context' => $currentContext,
            'available_contexts' => $availableContexts,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'activation_code' => fn () => $request->session()->get('activation_code'),
                'import_summary' => fn () => $request->session()->get('import_summary'),
                'client_integration_credentials' => fn () => $request->session()->get('client_integration_credentials'),
            ],
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function permissionsFor(User $user): array
    {
        return [
            'manageOrganizations' => $user->hasPermission('manageOrganizations'),
            'manageAccessControls' => $user->hasPermission('manageAccessControls'),
            'manageAdminRegistrations' => $user->hasPermission('manageAdminRegistrations'),
            'managePricingPlans' => $user->hasPermission('managePricingPlans'),
            'manageAppReleases' => $user->hasPermission('manageAppReleases'),
            'manageReadinessPackages' => $user->hasPermission('manageReadinessPackages'),
            'manageCenters' => $user->hasPermission('manageCenters'),
            'manageSchools' => $user->hasPermission('manageSchools'),
            'manageUsers' => $user->hasPermission('manageUsers'),
            'manageQuestionBank' => $user->hasPermission('manageQuestionBank'),
            'manageExams' => $user->hasPermission('manageExams'),
            'viewSupervisorMonitor' => $user->hasPermission('viewSupervisorMonitor'),
            'viewReports' => $user->hasPermission('viewReports'),
            'manageSettings' => $user->hasPermission('manageSettings'),
            'downloadOfflineServer' => $user->hasPermission('downloadOfflineServer'),
        ];
    }

    /**
     * @return array<int, array{label: string, href?: string, permission?: string, children?: array<int, array{label: string, href: string, permission?: string}>}>
     */
    private function navigationFor(User $user, ?array $context = null): array
    {
        $contextType = $context['type'] ?? null;
        $contextId = $context['id'] ?? null;
        $contextSource = $context['source'] ?? null;
        $secondaryBase = $contextType === 'secondary_school' && $contextId
            ? ($contextSource === 'legacy_school' ? '/secondary-school' : '/secondary-schools/'.$contextId)
            : '/secondary-school';
        $secondaryHref = fn (string $path): string => $secondaryBase.$path;
        $professionalBase = $contextType === 'professional_school' && $contextId
            ? '/professional-schools/'.$contextId
            : '/professional-schools';
        $cbtCenterBase = $contextType === 'cbt_center' && $contextId
            ? '/cbt-centers/'.$contextId
            : '/cbt-centers';
        $sharedSupervisionNavigation = $this->sharedSupervisionNavigation($user);

        if ($user->isSuperAdmin()) {
            $navigation = collect([
                ['label' => 'Dashboard', 'href' => '/dashboard'],
                ['label' => 'Platform', 'children' => [
                    ['label' => 'Organizations', 'href' => '/organizations', 'permission' => 'manageOrganizations'],
                    ['label' => 'Institutions', 'href' => '/institutions', 'permission' => 'manageSchools'],
                    ['label' => 'Applications', 'href' => '/admin-registrations', 'permission' => 'manageAdminRegistrations'],
                    ['label' => 'Pricing Plans', 'href' => '/pricing-plans', 'permission' => 'managePricingPlans'],
                    ['label' => 'App Releases', 'href' => '/app-releases', 'permission' => 'manageAppReleases'],
                    ['label' => 'Server Benchmarks', 'href' => '/server-benchmarks', 'permission' => 'manageReadinessPackages'],
                    ['label' => 'Secondary Schools', 'href' => '/secondary-schools', 'permission' => 'manageSchools'],
                    ['label' => 'Professional Schools', 'href' => '/professional-schools', 'permission' => 'manageSchools'],
                    ['label' => 'CBT Centers', 'href' => '/cbt-centers', 'permission' => 'manageCenters'],
                ]],
                ['label' => 'Autoboot', 'permission' => 'manageReadinessPackages', 'children' => [
                    ['label' => 'Candidates', 'href' => '/autoboot/candidates', 'permission' => 'manageReadinessPackages'],
                    ['label' => 'Subjects', 'href' => '/autoboot/subjects', 'permission' => 'manageReadinessPackages'],
                    ['label' => 'Question Banks', 'href' => '/autoboot/question-banks', 'permission' => 'manageReadinessPackages'],
                    ['label' => 'Questions', 'href' => '/autoboot/questions', 'permission' => 'manageReadinessPackages'],
                    ['label' => 'Packages', 'href' => '/offline-readiness-packages', 'permission' => 'manageReadinessPackages'],
                ]],
                ['label' => 'Admin', 'children' => [
                    ['label' => 'Users', 'href' => '/users', 'permission' => 'manageUsers'],
                    ['label' => 'Access Controls', 'href' => '/access-controls', 'permission' => 'manageAccessControls'],
                ]],
                ['label' => 'Manage Activation', 'href' => '/admin/manage-activation'],
                ['label' => 'Reports', 'children' => [
                    ['label' => 'Reports', 'href' => '/reports', 'permission' => 'viewReports'],
                ]],
                ['label' => 'Offline Server', 'href' => '/offline-server/download'],
                ['label' => 'Client App', 'href' => '/candidate-client/download'],
                ['label' => 'Activation Codes', 'href' => '/offline-activation-codes', 'permission' => 'downloadOfflineServer'],
                ['label' => 'Documentation', 'href' => '/documentation'],
            ]);
        } elseif ($sharedSupervisionNavigation !== []) {
            $navigation = collect([
                ['label' => 'Dashboard', 'href' => '/dashboard'],
                ['label' => 'Supervision', 'children' => $sharedSupervisionNavigation],
                ['label' => 'Documentation', 'href' => '/documentation'],
            ]);
        } elseif ($user->isInstitutionAdmin() && ! $contextType) {
            $institutionBase = $user->institution_id ? '/institutions/'.$user->institution_id : '/institutions';
            $departmentItems = $this->institutionDepartmentNavigation($user, $institutionBase);
            $navigation = collect([
                ['label' => 'Dashboard', 'href' => '/dashboard'],
                ['label' => 'Administration', 'children' => [
                    ['label' => 'Institution Profile', 'href' => $institutionBase, 'permission' => 'manageSettings'],
                    ['label' => 'Faculties', 'href' => $institutionBase.'/faculties', 'permission' => 'manageSchools'],
                    ['label' => 'Departments', 'href' => $institutionBase.'/departments', 'permission' => 'manageSchools'],
                    ['label' => 'Programmes', 'href' => $institutionBase.'/programmes', 'permission' => 'manageSchools'],
                    ['label' => 'Courses', 'href' => $institutionBase.'/courses', 'permission' => 'manageSchools'],
                ]],
                ['label' => 'Assessment', 'children' => [
                    ['label' => 'Question Bank', 'href' => '/question-bank', 'permission' => 'manageQuestionBank'],
                    ['label' => 'Questions', 'href' => '/questions', 'permission' => 'manageQuestionBank'],
                    ['label' => 'Exams/Assessment', 'href' => '/exams', 'permission' => 'manageExams'],
                ]],
                ...$departmentItems,
                ['label' => 'Reports', 'children' => [
                    ['label' => 'Results', 'href' => '/results', 'permission' => 'viewReports'],
                    ['label' => 'Academic Reports', 'href' => '/reports', 'permission' => 'viewReports'],
                ]],
                ['label' => 'Offline Server', 'href' => '/offline-server/download'],
                ['label' => 'Client App', 'href' => '/candidate-client/download'],
                ['label' => 'Activation Codes', 'href' => '/offline-activation-codes', 'permission' => 'downloadOfflineServer'],
                ['label' => 'Settings', 'href' => $institutionBase.'/edit', 'permission' => 'manageSettings'],
                ['label' => 'Documentation', 'href' => '/documentation'],
            ]);
        } elseif ($user->isTeacher()) {
            $navigation = collect([
                ['label' => 'Dashboard', 'href' => '/dashboard'],
                ['label' => 'Subjects', 'href' => '/subjects', 'permission' => 'manageQuestionBank'],
                ['label' => 'Topics', 'href' => '/topics', 'permission' => 'manageQuestionBank'],
                ['label' => 'Question Bank', 'href' => '/question-bank', 'permission' => 'manageQuestionBank'],
                ['label' => 'Questions', 'href' => '/questions', 'permission' => 'manageQuestionBank'],
                ['label' => 'Exams/Assessment', 'href' => '/exams', 'permission' => 'manageExams'],
                ['label' => 'Results', 'href' => '/results', 'permission' => 'viewReports'],
                ['label' => 'Offline Server', 'href' => '/offline-server/download'],
                ['label' => 'Client App', 'href' => '/candidate-client/download'],
                ['label' => 'Activation Codes', 'href' => '/offline-activation-codes', 'permission' => 'downloadOfflineServer'],
                ['label' => 'Documentation', 'href' => '/documentation'],
            ]);
        } elseif ($user->isFacilitator()) {
            if ($user->isInstitutionLecturer()) {
                $navigation = collect($this->institutionLecturerNavigation($user));
            } else {
                $base = $user->professional_school_id ? '/professional-schools/'.$user->professional_school_id : '/professional-schools';
                $navigation = collect([
                    ['label' => 'Dashboard', 'href' => '/dashboard'],
                    ['label' => 'Courses', 'href' => $base.'/courses', 'permission' => 'manageQuestionBank'],
                    ['label' => 'Modules', 'href' => $base.'/modules', 'permission' => 'manageQuestionBank'],
                    ['label' => 'Question Bank', 'href' => $base.'/question-banks', 'permission' => 'manageQuestionBank'],
                    ['label' => 'Questions', 'href' => $base.'/questions', 'permission' => 'manageQuestionBank'],
                    ['label' => 'Exams/Assessment', 'href' => '/exams', 'permission' => 'manageExams'],
                    ['label' => 'Results', 'href' => '/results', 'permission' => 'viewReports'],
                    ['label' => 'Offline Server', 'href' => '/offline-server/download'],
                    ['label' => 'Client App', 'href' => '/candidate-client/download'],
                    ['label' => 'Activation Codes', 'href' => '/offline-activation-codes', 'permission' => 'downloadOfflineServer'],
                    ['label' => 'Documentation', 'href' => '/documentation'],
                ]);
            }
        } else {
            $navigation = collect(match ($contextType) {
                'secondary_school' => [
                    ['label' => 'Dashboard', 'href' => '/dashboard'],
                    ['label' => 'Admin', 'children' => [
                        ['label' => 'Academic Sessions', 'href' => $secondaryHref('/academic-sessions'), 'permission' => 'manageSchools'],
                        ['label' => 'Terms', 'href' => $secondaryHref('/terms'), 'permission' => 'manageSchools'],
                        ['label' => 'Classes', 'href' => $secondaryHref('/classes'), 'permission' => 'manageSchools'],
                        ['label' => 'Class Arms', 'href' => $secondaryHref('/arms'), 'permission' => 'manageSchools'],
                        ['label' => 'Students', 'href' => $secondaryHref('/students')],
                        ['label' => 'Student Groups', 'href' => $secondaryHref('/student-groups'), 'permission' => 'manageSchools'],
                        ['label' => 'Teachers', 'href' => $secondaryHref('/teachers'), 'permission' => 'manageSchools', 'feature' => 'teacher_management'],
                    ]],
                    ['label' => 'Exam', 'children' => [
                        ['label' => 'Subjects', 'href' => '/subjects', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Topics', 'href' => '/topics', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Question Bank', 'href' => '/question-bank', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Questions', 'href' => '/questions', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Exams/Assessment', 'href' => '/exams', 'permission' => 'manageExams'],
                    ]],
                    ['label' => 'Results', 'href' => '/results', 'permission' => 'viewReports'],
                    ['label' => 'Reports', 'href' => '/reports', 'permission' => 'viewReports', 'feature' => 'custom_reports'],
                    ['label' => 'Offline Server', 'href' => '/offline-server/download'],
                    ['label' => 'Client App', 'href' => '/candidate-client/download'],
                    ['label' => 'Activation Codes', 'href' => '/offline-activation-codes', 'permission' => 'downloadOfflineServer'],
                    ['label' => 'Documentation', 'href' => '/documentation'],
                    ['label' => 'Settings', 'href' => '/settings', 'permission' => 'manageSettings'],
                ],
                'professional_school' => [
                    ['label' => 'Dashboard', 'href' => '/dashboard'],
                    ['label' => 'Academics', 'children' => [
                        ['label' => 'Programmes', 'href' => $professionalBase.'/programmes', 'permission' => 'manageSchools'],
                        ['label' => 'Courses', 'href' => $professionalBase.'/courses', 'permission' => 'manageSchools'],
                        ['label' => 'Modules', 'href' => $professionalBase.'/modules', 'permission' => 'manageSchools'],
                        ['label' => 'Training Batches', 'href' => $professionalBase.'/training-batches', 'permission' => 'manageSchools'],
                    ]],
                    ['label' => 'Candidates', 'children' => [
                        ['label' => 'Candidates / Trainees', 'href' => $professionalBase.'/candidates', 'permission' => 'manageExams'],
                        ['label' => 'Facilitators', 'href' => $professionalBase.'/facilitators', 'permission' => 'manageSchools', 'feature' => 'facilitator_management'],
                    ]],
                    ['label' => 'Exam', 'children' => [
                        ['label' => 'Question Bank', 'href' => $professionalBase.'/question-banks', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Questions', 'href' => $professionalBase.'/questions', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Exams/Assessment', 'href' => '/exams', 'permission' => 'manageExams'],
                    ]],
                    ['label' => 'Reports', 'children' => [
                        ['label' => 'Results', 'href' => '/results', 'permission' => 'viewReports'],
                        ['label' => 'Certificates', 'href' => '/verify-certificate', 'permission' => 'viewReports', 'feature' => 'certificate_generation'],
                        ['label' => 'Reports', 'href' => '/reports', 'permission' => 'viewReports', 'feature' => 'custom_reports'],
                    ]],
                    ['label' => 'Documentation', 'href' => '/documentation'],
                    ['label' => 'Offline Server', 'href' => '/offline-server/download'],
                    ['label' => 'Client App', 'href' => '/candidate-client/download'],
                    ['label' => 'Activation Codes', 'href' => '/offline-activation-codes', 'permission' => 'downloadOfflineServer'],
                    ['label' => 'Settings', 'href' => '/settings', 'permission' => 'manageSettings'],
                ],
                'cbt_center' => [
                    ['label' => 'Dashboard', 'href' => '/dashboard'],
                    ['label' => 'Candidates', 'children' => [
                        ['label' => 'Candidates', 'href' => $cbtCenterBase.'/candidates', 'permission' => 'manageExams'],
                        ['label' => 'Candidate Groups', 'href' => '/candidate-groups', 'permission' => 'manageExams'],
                    ]],
                    ['label' => 'Exam', 'children' => [
                        ['label' => 'Subjects', 'href' => '/subjects', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Topics', 'href' => '/topics', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Question Bank', 'href' => $cbtCenterBase.'/question-banks', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Questions', 'href' => '/questions', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Exams/Assessment', 'href' => '/exams', 'permission' => 'manageExams'],
                    ]],
                    ['label' => 'Reports', 'children' => [
                        ['label' => 'Results', 'href' => '/results', 'permission' => 'viewReports'],
                        ['label' => 'Reports', 'href' => '/reports', 'permission' => 'viewReports', 'feature' => 'custom_reports'],
                    ]],
                    ['label' => 'Documentation', 'href' => '/documentation'],
                    ['label' => 'Offline Server', 'href' => '/offline-server/download'],
                    ['label' => 'Client App', 'href' => '/candidate-client/download'],
                    ['label' => 'Activation Codes', 'href' => '/offline-activation-codes', 'permission' => 'downloadOfflineServer'],
                    ['label' => 'Center Settings', 'href' => $cbtCenterBase.'/edit', 'permission' => 'manageCenters'],
                ],
                default => [
                    ['label' => 'Dashboard', 'href' => '/dashboard'],
                    ['label' => 'Candidates', 'children' => [
                        ['label' => 'Candidates', 'href' => '/candidates', 'permission' => 'manageExams'],
                        ['label' => 'Candidate Groups', 'href' => '/candidate-groups', 'permission' => 'manageExams'],
                    ]],
                    ['label' => 'Questions', 'children' => [
                        ['label' => 'Subjects', 'href' => '/subjects', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Topics', 'href' => '/topics', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Question Bank', 'href' => '/question-bank', 'permission' => 'manageQuestionBank'],
                        ['label' => 'Questions', 'href' => '/questions', 'permission' => 'manageQuestionBank'],
                    ]],
                    ['label' => 'Exams', 'children' => [
                        ['label' => 'Exams/Assessment', 'href' => '/exams', 'permission' => 'manageExams'],
                    ]],
                    ['label' => 'Reports', 'children' => [
                        ['label' => 'Results', 'href' => '/results'],
                        ['label' => 'Reports', 'href' => '/reports', 'permission' => 'viewReports', 'feature' => 'custom_reports'],
                    ]],
                    ['label' => 'Admin', 'children' => [
                        ['label' => 'Users', 'href' => '/users', 'permission' => 'manageUsers'],
                    ]],
                    ['label' => 'Documentation', 'href' => '/documentation'],
                    ['label' => 'Offline Server', 'href' => '/offline-server/download'],
                    ['label' => 'Client App', 'href' => '/candidate-client/download'],
                    ['label' => 'Activation Codes', 'href' => '/offline-activation-codes', 'permission' => 'downloadOfflineServer'],
                    ['label' => 'Settings', 'href' => '/settings', 'permission' => 'manageSettings'],
                ],
            });
        }

        if ($contextType === 'institution' && $user->institution_id && ! $user->isInstitutionLecturer()) {
            $institutionBase = '/institutions/'.$user->institution_id;
            $departmentItems = $this->institutionDepartmentNavigation($user, $institutionBase);
            $navigation = collect([
                ['label' => 'Dashboard', 'href' => '/dashboard'],
                ['label' => 'Administration', 'children' => [
                    ['label' => 'Institution Profile', 'href' => $institutionBase, 'permission' => 'manageSettings'],
                    ['label' => 'Faculties', 'href' => $institutionBase.'/faculties', 'permission' => 'manageSchools'],
                    ['label' => 'Departments', 'href' => $institutionBase.'/departments', 'permission' => 'manageSchools'],
                    ['label' => 'Programmes', 'href' => $institutionBase.'/programmes', 'permission' => 'manageSchools'],
                    ['label' => 'Courses', 'href' => $institutionBase.'/courses', 'permission' => 'manageSchools'],
                ]],
                ['label' => 'Assessment', 'children' => [
                    ['label' => 'Question Bank', 'href' => '/question-bank', 'permission' => 'manageQuestionBank'],
                    ['label' => 'Questions', 'href' => '/questions', 'permission' => 'manageQuestionBank'],
                    ['label' => 'Exams/Assessment', 'href' => '/exams', 'permission' => 'manageExams'],
                ]],
                ...$departmentItems,
                ['label' => 'Reports', 'children' => [
                    ['label' => 'Results', 'href' => '/results', 'permission' => 'viewReports'],
                    ['label' => 'Academic Reports', 'href' => '/reports', 'permission' => 'viewReports'],
                ]],
                ['label' => 'Offline Server', 'href' => '/offline-server/download'],
                ['label' => 'Client App', 'href' => '/candidate-client/download'],
                ['label' => 'Activation Codes', 'href' => '/offline-activation-codes', 'permission' => 'downloadOfflineServer'],
                ['label' => 'Settings', 'href' => $institutionBase.'/edit', 'permission' => 'manageSettings'],
                ['label' => 'Documentation', 'href' => '/documentation'],
            ]);
        }

        if ($contextType === 'organization' && $user->organization_id) {
            $organizationHref = '/organizations/'.$user->organization_id;
            $institutionItems = [];

            if ($user->organization?->secondarySchools()->exists()) {
                $institutionItems[] = ['label' => 'Secondary Schools', 'href' => $organizationHref];
            }

            if ($user->organization?->professionalSchools()->exists()) {
                $institutionItems[] = ['label' => 'Professional Schools', 'href' => $organizationHref];
            }

            if ($user->organization?->cbtCenters()->exists()) {
                $institutionItems[] = ['label' => 'CBT Centers', 'href' => $organizationHref];
            }

            if ($institutionItems !== []) {
                $navigation->push(['label' => 'Institutions', 'children' => $institutionItems]);
            }
        }

        if ($contextType === 'organization'
            && $contextId
            && ($user->isOrganizationAdmin() || ($user->isSuperAdmin() && $user->hasPermission('manageOrganizations')))) {
            $navigation->push([
                'label' => 'Website Integrations',
                'href' => '/organizations/'.$contextId.'/integrations',
            ]);
        }

        if ($user->isSuperAdmin() && $contextType) {
            $manageActivation = ['label' => 'Manage Activation', 'href' => '/admin/manage-activation'];

            if (! $navigation->contains(fn (array $item): bool => ($item['href'] ?? null) === $manageActivation['href'])) {
                $navigation->push($manageActivation);
            }
        }

        if ($user->canManageOrganizationLicense()
            && ! $navigation->contains(fn (array $item): bool => ($item['href'] ?? null) === '/license-activation')) {
            $navigation->push(['label' => 'License Activation', 'href' => '/license-activation']);
        }

        if ($user->canManageOrganizationLicense()
            && ! $navigation->contains(fn (array $item): bool => ($item['href'] ?? null) === '/registered-servers')) {
            $navigation->push(['label' => 'Registered Servers', 'href' => '/registered-servers']);
        }

        $filteredNavigation = $this->filterNavigation($navigation->all(), $user);

        if ($user->canManageOrganizationLicense()
            && ! collect($filteredNavigation)->contains(fn (array $item): bool => ($item['href'] ?? null) === '/offline-server/download')) {
            $filteredNavigation[] = ['label' => 'Offline Server', 'href' => '/offline-server/download'];
        }

        return $filteredNavigation;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function institutionDepartmentNavigation(User $user, string $institutionBase): array
    {
        if (! $user->institution_id) {
            return [
                ['label' => 'Candidates', 'children' => [
                    ['label' => 'Candidates', 'href' => '/candidates', 'permission' => 'manageExams'],
                    ['label' => 'Candidate Groups', 'href' => '/candidate-groups', 'permission' => 'manageExams'],
                ]],
            ];
        }

        $departments = Department::query()
            ->where('institution_id', $user->institution_id)
            ->orderBy('name')
            ->limit(30)
            ->get(['id', 'name', 'code']);

        return $departments->map(fn (Department $department): array => [
            'label' => $this->departmentNavigationLabel($department),
            'children' => [
                ['label' => 'Lecturers', 'href' => '/institutions/'.$user->institution_id.'/departments/'.$department->id.'/lecturers', 'permission' => 'manageSchools'],
                ['label' => 'Candidates', 'href' => '/candidates?department_id='.$department->id, 'permission' => 'manageExams'],
                ['label' => 'Candidate Groups', 'href' => '/candidate-groups?department_id='.$department->id, 'permission' => 'manageExams'],
            ],
        ])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function institutionLecturerNavigation(User $user): array
    {
        $courses = $user->assignedCourses()
            ->where('courses.institution_id', $user->institution_id)
            ->orderByRaw('COALESCE(courses.code, courses.name)')
            ->get(['courses.id', 'courses.name', 'courses.code']);

        $courseItems = $courses->map(fn ($course): array => [
            'label' => $this->courseNavigationLabel($course),
            'children' => [
                ['label' => 'Question Bank', 'href' => '/question-bank?course_id='.$course->id, 'permission' => 'manageQuestionBank'],
                ['label' => 'Questions', 'href' => '/questions?course_id='.$course->id, 'permission' => 'manageQuestionBank'],
                ['label' => 'Assessments', 'href' => '/exams?category=assessment&course_id='.$course->id, 'permission' => 'manageExams'],
                ['label' => 'Create Assessment', 'href' => '/exams/create?category=assessment&course_id='.$course->id, 'permission' => 'manageExams'],
            ],
        ])->values()->all();

        return [
            ['label' => 'Dashboard', 'href' => '/dashboard'],
            ...$courseItems,
            ['label' => 'Candidates', 'href' => '/candidates?department_id='.$user->department_id, 'permission' => 'manageExams'],
            ['label' => 'Candidate Groups', 'href' => '/candidate-groups?department_id='.$user->department_id, 'permission' => 'manageExams'],
            ['label' => 'Results', 'href' => '/results', 'permission' => 'viewReports'],
            ['label' => 'Offline Server', 'href' => '/offline-server/download'],
            ['label' => 'Documentation', 'href' => '/documentation'],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sharedSupervisionNavigation(User $user): array
    {
        if (! Schema::hasTable('exam_supervisors')) {
            return [];
        }

        $assignments = $user->supervisedExams()
            ->with('course:id,name,code')
            ->whereNull('exam_supervisors.revoked_at')
            ->whereIn('exams.status', [Exam::STATUS_ACTIVE, Exam::STATUS_SCHEDULED])
            ->orderByRaw('CASE WHEN exams.status = ? THEN 0 ELSE 1 END', [Exam::STATUS_ACTIVE])
            ->orderBy('exams.starts_at')
            ->limit(20)
            ->get(['exams.id', 'exams.title', 'exams.course_id']);

        return $assignments->map(fn (Exam $exam): array => [
            'label' => $this->supervisionAssessmentNavigationLabel($exam),
            'href' => '/exams/'.$exam->id.'/monitor',
        ])->values()->all();
    }

    private function roleLabelFor(User $user): string
    {
        return $user->isInstitutionLecturer() ? 'Lecturer' : AccessControl::roleLabel($user->role);
    }

    private function courseNavigationLabel($course): string
    {
        $code = str((string) ($course->code ?? ''))->squish()->upper()->toString();

        if ($code !== '') {
            return $code;
        }

        return str($course->name)->squish()->limit(16, '')->toString() ?: 'Course';
    }

    private function supervisionAssessmentNavigationLabel(Exam $exam): string
    {
        $title = str($exam->title)->squish()->limit(32, '')->toString() ?: 'Assessment';
        $course = $exam->course ? $this->courseNavigationLabel($exam->course) : '';

        return $course !== '' ? "{$title} - {$course}" : $title;
    }

    private function departmentNavigationLabel(Department $department): string
    {
        $firstWord = str($department->name)->squish()->before(' ')->toString();

        return ($firstWord !== '' ? $firstWord : 'Department').' Dept';
    }

    /**
     * @param  array<int, array<string, mixed>>  $navigation
     * @return array<int, array<string, mixed>>
     */
    private function filterNavigation(array $navigation, User $user): array
    {
        return collect($navigation)
            ->map(function (array $item) use ($user): ?array {
                if (isset($item['children'])) {
                    $item['children'] = $this->filterNavigation($item['children'], $user);

                    return count($item['children']) > 0 ? $item : null;
                }

                $hasPermission = ! isset($item['permission']) || $user->hasPermission($item['permission']);
                $hasFeature = ! isset($item['feature']) || app(PlanFeatureService::class)->hasFeature($user, $item['feature']);

                return $hasPermission && $hasFeature ? $item : null;
            })
            ->filter()
            ->values()
            ->all();
    }
}
