<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Models\AttendanceDevice;
use App\Modules\HR\Services\Punches;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Services\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * استقبال أجهزة البصمة التي ترسل بنفسها (بروتوكول ADMS في أجهزة ZKTeco وما يوافقها).
 * الجهاز بلا كلمة مرور، فلا يُقبل إلا رقم تسلسلي سجلته شركة، ولا يُعاد إليه أي بيان.
 */
class DeviceController
{
    public function __invoke(Request $request, Tenancy $tenancy, Punches $punches)
    {
        $serial = (string) $request->query('SN');
        $row = preg_match('/^[\w-]{4,50}$/', $serial) ? DB::connection('platform')->table('devices')->where('serial', $serial)->first() : null;
        // البصمات تُحفظ حتى لو توقف الاشتراك، فلا تضيع أيام عند التجديد
        $company = $row ? Company::where('is_ready', true)->find($row->company_id) : null;
        if (! $company) {
            return $this->text('ERROR: unknown device', 403);
        }

        return $tenancy->run($company, function () use ($request, $serial, $punches) {
            $device = AttendanceDevice::where('serial', $serial)->where('is_active', true)->first();
            if (! $device) {
                return $this->text('ERROR: unknown device', 403);
            }
            $device->update(['last_seen_at' => now()]);
            if ($request->is('iclock/cdata') && $request->isMethod('post')) {
                return $this->text('OK: '.($request->query('table') === 'ATTLOG' ? $punches->store($device->branch_id, $device->id, substr($request->getContent(), 0, 2_000_000)) : 0));
            }
            if ($request->is('iclock/cdata')) {
                return $this->text(implode("\n", ["GET OPTION FROM: $serial", 'ATTLOGStamp=None', 'OPERLOGStamp=9999', 'ATTPHOTOStamp=9999', 'ErrorDelay=30', 'Delay=10', 'TransTimes=00:00;14:00', 'TransInterval=1', 'TransFlag=TransData AttLog', 'TimeZone=3', 'Realtime=1', 'Encrypt=None'])."\n");
            }

            return $this->text('OK');
        });
    }

    private function text(string $body, int $status = 200)
    {
        return response($body, $status, ['Content-Type' => 'text/plain']);
    }
}
