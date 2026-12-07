<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class SystemHealthController extends Controller
{
    public function health(): JsonResponse
    {
        return response()->json([
            'data' => [
                'status' => 'healthy',
                'service' => 'hms-backend',
                'version' => '1.0.0',
                'timestamp' => now()->toIso8601String(),
            ],
        ]);
    }

    public function ready(): JsonResponse
    {
        $checks = ['database' => 'ok', 'redis' => 'ok'];
        $healthy = true;

        try {
            DB::select('SELECT 1');
        } catch (\Throwable) {
            $checks['database'] = 'error';
            $healthy = false;
        }

        try {
            Redis::connection()->ping();
        } catch (\Throwable) {
            $checks['redis'] = 'error';
            $healthy = false;
        }

        return response()->json(['data' => ['ready' => $healthy, 'checks' => $checks]], $healthy ? 200 : 503);
    }

    public function openapi(): JsonResponse
    {
        return response()->json([
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Enterprise HMS API',
                'version' => '1.0.0',
                'description' => 'Multi-tenant Hospital Management System REST API (/api/v1)',
            ],
            'servers' => [['url' => '/api/v1']],
            'paths' => [
                '/health' => ['get' => ['summary' => 'Liveness probe']],
                '/ready' => ['get' => ['summary' => 'Readiness probe (PostgreSQL & Redis)']],
                '/auth/login' => ['post' => ['summary' => 'Authenticate tenant user or platform admin']],
                '/auth/me' => ['get' => ['summary' => 'Current authenticated profile, roles, permissions, branches']],
                '/auth/sessions' => ['get' => ['summary' => 'List active sessions']],
                '/auth/mfa/setup' => ['post' => ['summary' => 'Begin TOTP MFA enrollment']],
                '/auth/mfa/confirm' => ['post' => ['summary' => 'Verify and activate TOTP MFA']],
                '/hospital/dashboard' => ['get' => ['summary' => 'Hospital administration live metrics']],
                '/hospital/profile' => ['get' => ['summary' => 'Get hospital profile'], 'patch' => ['summary' => 'Update hospital profile & branding']],
                '/branches' => ['get' => ['summary' => 'List branches'], 'post' => ['summary' => 'Create branch']],
                '/departments' => ['get' => ['summary' => 'List departments'], 'post' => ['summary' => 'Create department']],
                '/specialties' => ['get' => ['summary' => 'List specialties'], 'post' => ['summary' => 'Create specialty']],
                '/operating-hours' => ['get' => ['summary' => 'List operating hours'], 'put' => ['summary' => 'Update branch weekly hours']],
                '/holidays' => ['get' => ['summary' => 'List holidays'], 'post' => ['summary' => 'Create holiday']],
                '/service-catalog' => ['get' => ['summary' => 'List service catalog'], 'post' => ['summary' => 'Create service item']],
                '/policies' => ['get' => ['summary' => 'List hospital policies'], 'post' => ['summary' => 'Create policy draft']],
                '/numbering-sequences' => ['get' => ['summary' => 'List numbering sequences'], 'post' => ['summary' => 'Save numbering sequence']],
                '/users' => ['get' => ['summary' => 'List hospital staff users'], 'post' => ['summary' => 'Create staff user']],
                '/roles' => ['get' => ['summary' => 'List RBAC roles'], 'post' => ['summary' => 'Create custom hospital role']],
                '/audit-logs' => ['get' => ['summary' => 'List tamper-evident audit logs']],
                '/audit-logs/verify' => ['get' => ['summary' => 'Verify SHA-256 audit hash chain']],
                '/patients' => ['get' => ['summary' => 'Search Master Patient Index'], 'post' => ['summary' => 'Register patient with atomic MPI code']],
                '/patients/check-duplicates' => ['post' => ['summary' => 'Score potential duplicate patients']],
                '/patients/merge' => ['post' => ['summary' => 'Controlled merge of duplicate patient records']],
                '/doctors' => ['get' => ['summary' => 'List hospital doctors'], 'post' => ['summary' => 'Create doctor profile']],
                '/doctors/{doctor}/availability' => ['get' => ['summary' => 'Compute open booking slots for date']],
                '/appointments' => ['get' => ['summary' => 'List appointments'], 'post' => ['summary' => 'Book appointment with concurrency lock']],
                '/queue' => ['get' => ['summary' => 'List reception priority queue'], 'post' => ['summary' => 'Walk-in or appointment check-in']],
                '/opd/dashboard' => ['get' => ['summary' => 'OPD clinician workspace overview']],
                '/encounters' => ['get' => ['summary' => 'List clinical encounters'], 'post' => ['summary' => 'Start OPD encounter']],
                '/clinical-notes/{clinicalNote}/sign' => ['post' => ['summary' => 'Sign and lock clinical note']],
                '/clinical-notes/{clinicalNote}/amend' => ['post' => ['summary' => 'Create versioned amendment on signed note']],
                '/wards/board' => ['get' => ['summary' => 'Live ward, room & bed occupancy board']],
                '/admissions' => ['get' => ['summary' => 'List inpatient admissions'], 'post' => ['summary' => 'Request inpatient admission']],
                '/admissions/{admission}/admit' => ['post' => ['summary' => 'Allocate bed and admit patient atomically']],
                '/admissions/{admission}/transfer' => ['post' => ['summary' => 'Transfer inpatient between beds']],
                '/admissions/{admission}/discharge' => ['post' => ['summary' => 'Complete inpatient discharge and release bed']],
                '/emergency/visits' => ['get' => ['summary' => 'List ED triage visits'], 'post' => ['summary' => 'Triage emergency arrival']],
                '/ot/surgeries' => ['get' => ['summary' => 'List scheduled surgeries'], 'post' => ['summary' => 'Schedule surgery with conflict lock']],
                '/icu/overview' => ['get' => ['summary' => 'ICU telemetry bindings, critical alerts & flowsheet']],
                '/maternity/records' => ['get' => ['summary' => 'List maternity & newborn records'], 'post' => ['summary' => 'Register antenatal/maternity episode']],
                '/pharmacy/medications' => ['get' => ['summary' => 'List medication formulary & FEFO stock'], 'post' => ['summary' => 'Add medication']],
                '/prescriptions' => ['get' => ['summary' => 'List prescriptions'], 'post' => ['summary' => 'Create prescription with allergy review']],
                '/prescriptions/{prescription}/dispense' => ['post' => ['summary' => 'Dispense signed prescription using FEFO batch locking']],
                '/lab/orders' => ['get' => ['summary' => 'List LIS laboratory orders'], 'post' => ['summary' => 'Order lab test']],
                '/billing/invoices' => ['get' => ['summary' => 'List patient invoices'], 'post' => ['summary' => 'Create & issue invoice with exact decimal totals']],
                '/billing/invoices/{invoice}/payments' => ['post' => ['summary' => 'Collect immutable payment receipt and post GL entry']],
                '/insurance/claims' => ['get' => ['summary' => 'List insurance claims'], 'post' => ['summary' => 'Submit insurance claim']],
                '/accounting/journals' => ['get' => ['summary' => 'List double-entry GL journal entries'], 'post' => ['summary' => 'Post balanced manual journal entry']],
                '/accounting/reports' => ['get' => ['summary' => 'Generate Trial Balance, Income Statement, and Balance Sheet']],
                '/lab/orders/{labOrder}/verify' => ['post' => ['summary' => 'Verify and lock laboratory result']],
                '/radiology/orders' => ['get' => ['summary' => 'List radiology imaging worklist'], 'post' => ['summary' => 'Order imaging study']],
                '/blood-bank/inventory' => ['get' => ['summary' => 'List blood units & transfusion requests']],
                '/devices' => ['get' => ['summary' => 'List medical devices & gateway ingestion log'], 'post' => ['summary' => 'Register medical device']],
                '/platform/dashboard' => ['get' => ['summary' => 'Platform Super Admin live metrics']],
                '/platform/tenants' => ['get' => ['summary' => 'List hospitals'], 'post' => ['summary' => 'Onboard hospital']],
                '/platform/plans' => ['get' => ['summary' => 'List subscription plans'], 'post' => ['summary' => 'Create subscription plan']],
                '/platform/providers' => ['get' => ['summary' => 'List encrypted integration providers'], 'post' => ['summary' => 'Add provider']],
            ],
        ]);
    }
}
