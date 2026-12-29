<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\InitialSetup;
use App\Modules\Core\Services\Storage;
use App\Modules\Core\Support\SafeUrl;
use App\Modules\Core\Support\Secret;
use App\Modules\HR\Models\AttendanceRecord;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Leave;
use App\Modules\HR\Models\PayrollLine;
use App\Modules\Office\Models\ChatRoom;
use App\Modules\Office\Models\EmployeeRequest;
use App\Modules\Office\Models\Letter;
use App\Modules\Office\Models\LetterTemplate;
use App\Modules\Office\Models\Message;
use App\Modules\Office\Support\ScreenHelp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class OfficeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $a;
    private Branch $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 18:00');
        $this->admin = app(InitialSetup::class)->run(['company_name' => 'شركة التجربة', 'business_type' => 'general', 'reporting_currency' => 'SAR', 'country_code' => 'SA', 'branch_name' => 'جدة', 'name' => 'المدير', 'username' => 'admin', 'password' => 'secret123'])->fresh();
        $this->a = Branch::sole();
        $this->b = Branch::create(['number' => 2, 'name' => 'عدن', 'country_code' => 'YE', 'currency_code' => 'YER', 'tax_rate' => 0, 'is_active' => true]);
        $this->actingAs($this->admin)->post('current-branch', ['branch_id' => $this->a->id]);
    }

    protected function tearDown(): void
    {
        DB::connection('platform')->table('devices')->delete();
        parent::tearDown();
    }

    /** موظف وحسابه كما ينشئهما المدير من الشاشات. */
    private function worker(string $name, string $role = 'موظف', array $extra = []): User
    {
        $this->as($this->admin);
        $this->post('employees', $extra + ['branch_id' => $this->a->id, 'number' => Employee::nextNumber(), 'name' => $name, 'hired_on' => '2025-01-01', 'annual_leave' => '21', 'basic' => '3000', 'housing' => '750', 'transport' => '300'])->assertSessionHasNoErrors();
        $e = Employee::withoutGlobalScopes()->where('name', $name)->sole();
        $username = 'u'.$e->id;
        $this->post('users', ['name' => $name, 'username' => $username, 'role_id' => Role::where('name', $role)->value('id'), 'password' => 'temp12345', 'branches' => [$e->branch_id], 'is_active' => 1, 'employee_id' => $e->id])->assertSessionHasNoErrors();

        return tap(User::where('username', $username)->sole())->update(['must_change_password' => false])->fresh();
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->actingAs($user->fresh())->withSession(['branch_id' => $user->is($this->admin) ? $this->a->id : null]);
    }

    public function test_every_user_is_an_employee_except_the_system_admin(): void
    {
        $this->assertNull($this->admin->employee);
        $u = $this->worker('سالم');
        $this->assertSame('سالم', $u->employee->name);
        // مستخدم بلا ملف مختار يُنشأ له ملف
        $this->post('users', ['name' => 'خالد', 'username' => 'khaled', 'role_id' => Role::where('name', 'موظف مبيعات')->value('id'), 'password' => 'temp12345', 'branches' => [$this->b->id], 'is_active' => 1])->assertSessionHasNoErrors();
        $k = User::where('username', 'khaled')->sole();
        $this->assertSame([$this->b->id, 'خالد'], [$k->employee->branch_id, $k->employee->name]);
        // ملف له حساب لا يُربط بحساب آخر
        $this->post('users', ['name' => 'x', 'username' => 'xx', 'role_id' => Role::where('name', 'موظف')->value('id'), 'password' => 'temp12345', 'branches' => [$this->a->id], 'is_active' => 1, 'employee_id' => $u->employee->id])->assertSessionHasErrors('employee_id');
        // بعد آخر يوم عمل يتوقف الدخول
        $u->employee->update(['left_on' => '2026-12-20']);
        $this->as($u)->get('me')->assertOk();
        $this->travelTo('2026-12-21 08:00');
        $this->as($u)->get('me')->assertRedirect(route('login'));
        $this->as($this->admin)->get('me')->assertOk()->assertDontSee('راتبي الشهري');
    }

    public function test_employee_sees_only_own_money_and_unexcused_absence_is_deducted(): void
    {
        $u = $this->worker('سالم');
        $other = $this->worker('ناصر');
        $this->as($this->admin)->post('attendance', ['branch_id' => $this->a->id, 'date' => '2026-12-01', 'rows' => [$u->employee->id => ['absent' => '1'], $other->employee->id => ['absent' => '1', 'excused' => '1']]])->assertSessionHasNoErrors();
        $this->post('payrolls', ['month' => '2026-12'])->assertSessionHasNoErrors();
        // 4050 ÷ 30 للغائب بلا عذر، ولا شيء على المعذور
        $this->assertEquals(['135.00', '0.00'], [PayrollLine::where('employee_id', $u->employee->id)->value('absence'), PayrollLine::where('employee_id', $other->employee->id)->value('absence')]);
        $line = PayrollLine::where('employee_id', $u->employee->id)->sole();
        $this->as($u)->get('me')->assertOk()->assertSee('4,050.00')->assertSee('135.00')->assertSee('3,915.00')->assertDontSee('ناصر');
        $this->get("me/payslips/{$line->id}")->assertNotFound();
        $this->as($this->admin)->post('payrolls/'.$line->payroll_id.'/post', ['date' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->as($u)->get("me/payslips/{$line->id}")->assertOk()->assertSee('3,915.00');
        $this->get('me')->assertSee('3,915.00');
        $this->as($other)->get("me/payslips/{$line->id}")->assertNotFound();
        foreach (['employees', 'payrolls', 'review', 'letters', 'emails', 'settings', 'integrations', 'templates', 'backup'] as $page) {
            $this->as($u)->get($page)->assertForbidden();
        }
    }

    public function test_requests_are_reviewed_and_applied(): void
    {
        $u = $this->worker('سالم', extra: ['bank_account' => 'SA0000000001']);
        $hr = $this->worker('منى', 'موظف موارد بشرية');
        $send = fn ($type, $data) => $this->as($u)->post("requests/$type", $data)->assertSessionHasNoErrors() ? EmployeeRequest::withoutGlobalScopes()->latest('id')->first() : null;
        $decide = fn ($r, $status = 'approved') => $this->as($hr)->post("requests/{$r->id}/decide", ['status' => $status, 'decision_note' => 'تم']);

        $leave = $send('leave', ['leave_type' => 'annual', 'from_date' => '2026-12-25', 'to_date' => '2026-12-27', 'body' => 'إجازة {days} أيام من {from} لـ{employee}']);
        $this->assertSame('إجازة 3 أيام من 2026-12-25 لـسالم', $leave->body);
        $this->assertSame(1, DB::table('message_recipients')->where('user_id', $hr->id)->whereNull('read_at')->count());
        $this->as($u)->post("requests/{$leave->id}/decide", ['status' => 'approved'])->assertForbidden();
        $decide($leave)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['approved', 3, $u->id, $hr->id], array_values(Leave::withoutGlobalScopes()->sole()->only('status', 'days', 'user_id', 'decided_by')));
        $decide($leave)->assertSessionHasErrors('status');
        $this->assertSame(1, DB::table('message_recipients')->where('user_id', $u->id)->count());

        // الحساب البنكي لا يتغير قبل الموافقة
        $bank = $send('bank', ['bank_name' => 'الأهلي', 'bank_account' => 'SA9999']);
        $this->assertSame('SA0000000001', $u->employee->fresh()->bank_account);
        $decide($bank)->assertSessionHasNoErrors();
        $this->assertSame('SA9999', $u->employee->fresh()->bank_account);

        $advance = $send('advance', ['amount' => '900', 'monthly' => '300', 'body' => 'سلفة {amount}']);
        $this->as($u)->post('requests/advance', ['amount' => '5', 'monthly' => '5', 'body' => 'x'])->assertSessionHasErrors('type');
        $this->post("requests/{$advance->id}/cancel")->assertSessionHasNoErrors();
        $decide($advance)->assertSessionHasErrors('status');

        $quit = $send('resignation', ['last_day' => '2027-01-15', 'body' => 'استقالة']);
        $decide($quit, 'rejected');
        $this->assertNull($u->employee->fresh()->left_on);
        $decide($send('resignation', ['last_day' => '2027-01-15', 'body' => 'استقالة']));
        $this->assertSame('2027-01-15', $u->employee->fresh()->left_on->format('Y-m-d'));

        // خطاب التعريف نصه من القالب، ولا يخرج قبل الموافقة
        $cert = $send('certificate', ['purpose' => 'البنك', 'template_id' => LetterTemplate::where('name', 'خطاب تعريف بالراتب')->value('id'), 'body' => 'نص مزور']);
        $this->assertStringContainsString('4,050.00', $cert->body);
        $this->assertStringNotContainsString('مزور', $cert->body);
        $this->as($u)->get("requests/{$cert->id}/pdf")->assertForbidden();
        $decide($cert);
        $this->assertStringStartsWith('%PDF', $this->as($u)->get("requests/{$cert->id}/pdf")->assertOk()->getContent());
        // لا يبت أحد في طلبه، ولا يفتح طلب غيره
        $this->as($hr)->post('requests/raise', ['amount' => '100', 'body' => 'زيادة'])->assertSessionHasNoErrors();
        $own = EmployeeRequest::withoutGlobalScopes()->latest('id')->first();
        $decide($own)->assertForbidden();
        $this->as($u)->get("requests/{$own->id}")->assertNotFound();
        $this->get("requests/{$own->id}/pdf")->assertNotFound();
    }

    public function test_reviewer_of_another_branch_sees_nothing(): void
    {
        $u = $this->worker('سالم');
        $far = $this->worker('بعيد', 'موظف موارد بشرية', ['branch_id' => $this->b->id]);
        $this->as($u)->post('requests/other', ['subject' => 'طلب', 'body' => 'نص'])->assertSessionHasNoErrors();
        $r = EmployeeRequest::withoutGlobalScopes()->sole();
        $this->assertSame(0, DB::table('message_recipients')->where('user_id', $far->id)->count());
        $this->as($far)->get("requests/{$r->id}")->assertNotFound();
        $this->post("requests/{$r->id}/decide", ['status' => 'approved'])->assertNotFound();
        $this->get('review')->assertOk()->assertDontSee('سالم');
    }

    public function test_messages_reach_only_their_recipients(): void
    {
        $a = $this->worker('أحمد', extra: ['department' => 'المبيعات']);
        $b = $this->worker('بدر', extra: ['department' => 'المبيعات']);
        $c = $this->worker('جابر', extra: ['department' => 'المستودع']);
        $this->as($c)->post('messages', ['audience' => 'department', 'department' => 'المبيعات', 'subject' => 'مساعدة', 'body' => 'أحتاج مساعدة', 'files' => [UploadedFile::fake()->createWithContent('خطة.pdf', '%PDF-1.4 test')]])->assertSessionHasNoErrors();
        $m = Message::sole();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $m->recipients->modelKeys());
        $file = $m->files()->sole();
        $this->as($a)->get("messages/{$m->id}")->assertOk()->assertSee('أحتاج مساعدة');
        $this->get("messages/{$m->id}/files/{$file->id}")->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $this->post('messages', ['reply_to' => $m->id, 'body' => 'سأساعدك'])->assertSessionHasNoErrors();
        $reply = Message::latest('id')->first();
        $this->assertSame([[$c->id], $m->id], [$reply->recipients->modelKeys(), $reply->parent_id]);
        // بدر لا يرى رد أحمد الموجه إلى جابر وحده، ومدير النظام لا يقرأ رسائل غيره
        $this->as($b)->get("messages/{$m->id}")->assertOk()->assertDontSee('سأساعدك');
        $this->get("messages/{$reply->id}")->assertNotFound();
        $this->as($this->admin)->get("messages/{$m->id}")->assertNotFound();
        $this->get("messages/{$m->id}/files/{$file->id}")->assertNotFound();
        $this->as($a)->post('messages', ['audience' => 'all', 'subject' => 'x', 'body' => 'y'])->assertForbidden();
        $this->as($this->admin)->post('messages', ['audience' => 'all', 'subject' => 'تعميم', 'body' => 'نص'])->assertSessionHasNoErrors();
        $this->assertCount(3, Message::latest('id')->first()->recipients);
        $this->post('messages', ['audience' => 'people', 'to' => [$a->id], 'subject' => 'x', 'body' => 'y', 'files' => [UploadedFile::fake()->create('a.php', 1)]])->assertSessionHasErrors('files.0');
    }

    public function test_fingerprint_device_to_payroll(): void
    {
        $early = $this->worker('مبكر');
        $late = $this->worker('متأخر');
        $gone = $this->worker('غائب');
        $away = $this->worker('مجاز');
        $this->as($this->admin)->post('attendance/shifts', ['name' => 'رسمي', 'starts_at' => '08:00', 'ends_at' => '17:00', 'grace_minutes' => '15', 'off_days' => ['5'], 'counts_overtime' => '1'])->assertSessionHasNoErrors();
        $shift = DB::table('shifts')->value('id');
        $this->post('attendance/people', ['people' => collect([$early, $late, $gone, $away])->mapWithKeys(fn ($u, $i) => [$u->employee->id => ['device_code' => (string) ($i + 1), 'shift_id' => $shift]])->all()])->assertSessionHasNoErrors();
        $this->post('attendance/devices', ['branch_id' => $this->a->id, 'name' => 'المدخل', 'serial' => 'ABC123456'])->assertSessionHasNoErrors();
        Leave::create(['branch_id' => $this->a->id, 'employee_id' => $away->employee->id, 'type' => 'annual', 'from_date' => '2026-12-13', 'to_date' => '2026-12-14', 'days' => 2, 'status' => 'approved', 'user_id' => $this->admin->id]);

        // الجهاز بلا جلسة، والرقم المجهول يُرفض
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get('iclock/cdata?SN=UNKNOWN99&options=all')->assertForbidden();
        $this->assertStringContainsString('ATTLOGStamp', $this->get('iclock/cdata?SN=ABC123456&options=all')->assertOk()->getContent());
        // 2026-12-13 أحد. والاثنان الآخران لم تصل فيهما بصمة أو كانا راحة
        $log = "1\t2026-12-13 07:55:00\t0\t1\t0\n1\t2026-12-13 19:10:00\t1\t1\t0\n2\t2026-12-13 08:40:00\t0\t1\t0\n2\t2026-12-13 17:00:00\t1\t1\t0\nbad line\n2\t2099-01-01 08:00:00\t0\n";
        foreach ([1, 2] as $again) {
            $r = $this->call('POST', 'iclock/cdata?SN=ABC123456&table=ATTLOG&Stamp=1', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $log);
            $this->assertSame('OK: 5', $r->assertOk()->getContent());
        }
        $this->assertSame(4, DB::table('attendance_punches')->count());

        $this->as($this->admin)->post('attendance/calculate', ['branch_id' => $this->a->id, 'from' => '2026-12-11', 'to' => '2026-12-14'])->assertSessionHasNoErrors();
        $rows = AttendanceRecord::withoutGlobalScopes()->get()->keyBy('employee_id');
        $this->assertCount(3, $rows);
        $this->assertSame([false, 0, 2.0], [$rows[$early->employee->id]->absent, $rows[$early->employee->id]->late_minutes, (float) $rows[$early->employee->id]->overtime_hours]);
        $this->assertSame([false, 40], [$rows[$late->employee->id]->absent, $rows[$late->employee->id]->late_minutes]);
        $this->assertTrue($rows[$gone->employee->id]->absent);

        // تصحيح الموظف المختص يثبت بعد إعادة الاحتساب
        $this->post('attendance', ['branch_id' => $this->a->id, 'date' => '2026-12-13', 'rows' => [$gone->employee->id => ['absent' => '0'], $late->employee->id => ['late_minutes' => '40', 'notes' => $rows[$late->employee->id]->notes]]])->assertSessionHasNoErrors();
        $this->post('attendance/calculate', ['branch_id' => $this->a->id, 'from' => '2026-12-13', 'to' => '2026-12-13'])->assertSessionHasNoErrors();
        $this->assertFalse($rows[$gone->employee->id]->fresh()->absent);
        $this->assertSame(['manual', 'device'], [$rows[$gone->employee->id]->fresh()->source, $rows[$late->employee->id]->fresh()->source]);
        // ملف الجهاز
        $this->post('attendance/import', ['branch_id' => $this->a->id, 'file' => UploadedFile::fake()->createWithContent('attlog.dat', "    3\t2026-12-14 08:00:00\t1\t0\t1\t0\r\n")])->assertSessionHasNoErrors();
        $this->assertSame(5, DB::table('attendance_punches')->count());
        $this->post('attendance/import', ['branch_id' => $this->a->id, 'file' => UploadedFile::fake()->createWithContent('x.txt', 'hello')])->assertSessionHasErrors('file');
    }

    public function test_letters_export_with_company_identity(): void
    {
        $this->put('settings', ['company_name' => 'شركة <التجربة> & أبناؤه', 'business_type' => 'general', 'reporting_currency' => 'SAR', 'cr_number' => '4030', 'brand_color' => '#0f766e', 'logo' => UploadedFile::fake()->image('logo.png', 300, 120), 'stamp' => UploadedFile::fake()->image('s.jpg', 200, 200)])->assertSessionHasNoErrors();
        $this->assertSame('image/png', $this->get('brand/logo')->assertOk()->headers->get('Content-Type'));
        $this->put('settings', ['company_name' => 'س', 'business_type' => 'general', 'reporting_currency' => 'SAR', 'logo' => UploadedFile::fake()->createWithContent('x.svg', '<svg onload="alert(1)"/>')])->assertSessionHasErrors('logo');
        $this->post('letters', ['date' => '2026-12-20', 'recipient' => 'السادة البنك', 'subject' => 'طلب', 'body' => "سطر & <b>\n\nثانٍ 4,050.00", 'signatory' => 'المدير'])->assertSessionHasNoErrors();
        $l = Letter::sole();
        $this->assertSame('1-26-00001', $l->number);
        $this->assertStringStartsWith('%PDF', $this->get("letters/{$l->id}/pdf")->assertOk()->getContent());
        $path = tempnam(sys_get_temp_dir(), 't');
        file_put_contents($path, $this->get("letters/{$l->id}/docx")->assertOk()->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        foreach (['word/document.xml', 'word/header1.xml', 'word/footer1.xml', '[Content_Types].xml'] as $part) {
            $this->assertNotFalse(simplexml_load_string($zip->getFromName($part)), $part);
        }
        $this->assertNotFalse($zip->getFromName('word/media/logo.png'));
        $this->assertStringNotContainsString('<b>', $zip->getFromName('word/document.xml'));
        // الختم لا يراه موظف عادي
        $this->as($this->worker('سالم'))->get('brand/stamp')->assertForbidden();
        $this->get('brand/logo')->assertOk();
        // إزالة الشعار تحذف ملفه
        $this->as($this->admin)->put('settings', ['company_name' => 'س', 'business_type' => 'general', 'reporting_currency' => 'SAR', 'remove_logo' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, StoredFile::count());
        $this->get('brand/logo')->assertNotFound();
    }

    public function test_storage_can_move_and_secrets_stay_hidden(): void
    {
        $files = [];
        Http::fake(function ($r) use (&$files) {
            $files['auth'] = $r->header('Authorization')[0] ?? '';

            return match ($r->method()) {
                'PUT' => tap(Http::response('', 201), function () use ($r, &$files) { $files[$r->url()] = $r->body(); }),
                'GET' => isset($files[$r->url()]) ? Http::response($files[$r->url()]) : Http::response('', 404),
                'DELETE' => tap(Http::response('', 204), function () use ($r, &$files) { unset($files[$r->url()]); }),
                default => Http::response('', 201),
            };
        });
        $storage = app(Storage::class);
        $file = $storage->save('أ.txt', 'text/plain', "binary\0data");
        $this->put('integrations/storage', ['storage_disk' => 'webdav', 'webdav_url' => 'http://93.184.216.34/dav', 'webdav_user' => 'u', 'webdav_password' => 'topsecret'])->assertSessionHasErrors('webdav_url');
        $this->put('integrations/storage', ['storage_disk' => 'webdav', 'webdav_url' => 'https://127.0.0.1/dav', 'webdav_user' => 'u', 'webdav_password' => 'topsecret'])->assertSessionHasErrors('webdav_url');
        $this->put('integrations/storage', ['storage_disk' => 'webdav', 'webdav_url' => 'https://93.184.216.34/dav', 'webdav_user' => 'u', 'webdav_password' => 'topsecret'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('topsecret', (string) Setting::get('webdav_password'));
        $this->assertSame('topsecret', Secret::get('webdav_password'));
        $this->get('integrations')->assertOk()->assertDontSee('topsecret');
        $this->assertStringNotContainsString('topsecret', DB::table('audit_logs')->pluck('changes')->join(''));
        $this->post('integrations/test/storage')->assertSessionHasNoErrors();
        $this->post('integrations/move')->assertSessionHasNoErrors();
        $file = $file->fresh();
        $this->assertSame(['webdav', null, "binary\0data"], [$file->disk, $file->content, $storage->content($file)]);
        $this->put('integrations/storage', ['storage_disk' => 'webdav', 'webdav_url' => 'https://93.184.216.34/other', 'webdav_user' => 'u'])->assertSessionHasErrors('webdav_url');
        $this->put('integrations/storage', ['storage_disk' => 's3', 's3_endpoint' => 'https://93.184.216.34', 's3_bucket' => 'erp', 's3_key' => 'AK', 's3_secret' => 'SK'])->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();
        $this->post('integrations/move')->assertSessionHasNoErrors();
        $this->assertSame(['s3', "binary\0data"], [$file->fresh()->disk, app(Storage::class)->content($file->fresh())]);
        $this->assertMatchesRegularExpression('~^AWS4-HMAC-SHA256 Credential=AK/\d{8}/auto/s3/aws4_request, SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=[0-9a-f]{64}$~', $files['auth']);
        $this->assertCount(2, $files);
    }

    public function test_server_backup_is_verified_pruned_and_downloadable(): void
    {
        $dir = sys_get_temp_dir().'/erp-files-'.bin2hex(random_bytes(4));
        config(['erp.files_path' => $dir]);
        $this->put('backup', ['target' => 'database', 'keep' => 3])->assertSessionHasErrors('target');
        $this->put('backup', ['target' => 'server', 'keep' => 3])->assertSessionHasNoErrors();
        foreach (range(1, 5) as $i) {
            $this->travel(1)->minutes();
            $this->post('backup/run')->assertSessionHasNoErrors();
        }
        $this->assertSame(3, DB::table('backup_runs')->count());
        $this->assertCount(3, glob("$dir/company-*/backups/*.gz"));
        $run = DB::table('backup_runs')->max('id');
        $this->post("backup/runs/$run", ['current_password' => 'no'])->assertSessionHasErrors();
        $body = $this->post("backup/runs/$run", ['current_password' => 'secret123'])->assertOk()->streamedContent();
        $this->assertStringContainsString('-- end of backup', gzdecode($body));
        $key = $this->postJson('backup/device', ['current_password' => 'secret123'])->assertOk()->json('key');
        $this->postJson('backup/device/file', ['key' => str_repeat('x', 48)])->assertForbidden();
        $this->postJson('backup/device/file', ['key' => $key])->assertOk();
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
        // تعذر الكتابة يُسجل ولا يُعد نسخة
        config(['erp.files_path' => '/proc/none']);
        $this->travel(2)->minutes();
        $this->post('backup/run')->assertSessionHasErrors('target');
        $this->assertNotNull(DB::table('backup_runs')->orderByDesc('id')->value('error'));
    }

    public function test_email_goes_through_the_company_service(): void
    {
        Http::fake(['api.resend.com/*' => Http::sequence()->push(['id' => 1])->push(['message' => 'bad key'], 401)]);
        $this->post('emails', ['to' => 'a@b.co', 'subject' => 's', 'body' => 'b'])->assertSessionHasErrors('to');
        $this->put('integrations/mail', ['mail_driver' => 'resend', 'mail_from' => 'info@company.co', 'mail_secret' => 're_123'])->assertSessionHasNoErrors();
        $this->post('letters', ['date' => '2026-12-20', 'recipient' => 'x', 'subject' => 'طلب', 'body' => 'نص'])->assertSessionHasNoErrors();
        $this->post('emails', ['to' => 'a@b.co', 'subject' => 'طلب', 'body' => 'مرفق', 'letter_id' => Letter::value('id')])->assertSessionHasNoErrors();
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer re_123') && $r['to'] === ['a@b.co'] && str_starts_with(base64_decode($r['attachments'][0]['content']), '%PDF'));
        $this->post('emails', ['to' => 'a@b.co', 'subject' => 'طلب', 'body' => 'x'])->assertSessionHasErrors('to');
        $this->assertSame([null, '401 bad key'], DB::table('outgoing_emails')->orderByDesc('id')->limit(2)->pluck('error')->reverse()->values()->all());
        $this->put('integrations/mail', ['mail_driver' => 'smtp', 'mail_from' => 'info@company.co', 'mail_host' => '10.0.0.5', 'mail_port' => '587'])->assertSessionHasErrors('mail_host');
        $this->assertSame([], SafeUrl::resolve('169.254.169.254'));
        $this->assertSame([], SafeUrl::resolve('::1'));
    }

    public function test_assistant_answers_within_permissions_and_prepares_requests(): void
    {
        $u = $this->worker('سالم');
        $ask = fn ($q) => $this->postJson('assistant', ['q' => $q])->assertOk();
        $this->as($u);
        $r = $ask('ابغى سلفة ١٬٥٠٠ ريال');
        $this->assertStringContainsString('requests/create/advance?amount=1500', $r->json('links.0.1'));
        $this->assertStringContainsString('from_date=2027-01-05&to_date=2027-01-09', $ask('جهز لي طلب اجازة من 2027-1-5 الى 2027-01-09')->json('links.0.1'));
        $this->assertStringContainsString('راتبي وخصمياتي', $ask('كم متبقي لي من راتبي')->json('answer'));
        // موظف بلا صلاحية لا يُدل على شاشات غيره
        $this->assertStringNotContainsString('مسير', $ask('كيف اسوي مسير الرواتب')->json('answer'));
        $this->assertStringContainsString('لم أجد', $ask('ما عاصمة فرنسا')->json('answer'));
        $this->as($this->admin);
        $this->assertStringContainsString('مسير الرواتب', $ask('كيف اسوي مسير الرواتب')->json('answer'));
        $this->assertStringContainsString('جهاز البصمة', $ask('كيف أربط جهاز البصمة؟')->json('answer'));
        $this->post('skills', ['name' => 'سياسة العهدة', 'keywords' => 'عهدة جوال لابتوب', 'content' => 'تُسلّم العهدة لأمين المستودع.'])->assertSessionHasNoErrors();
        $this->as($u);
        $this->assertStringContainsString('أمين المستودع', $ask('وين اسلم العهده')->json('answer'));
        $this->postJson('assistant/write', ['text' => 'x'])->assertNotFound();

        // النموذج على الخادم: لا يصله إلا السؤال والمراجع، وإن تعطل بقي جواب الدليل
        $this->as($this->admin)->put('integrations/assistant', ['assistant_engine' => 'server', 'assistant_url' => 'https://93.184.216.34/v1', 'assistant_server_model' => 'qwen3:8b'])->assertSessionHasNoErrors();
        Http::fake(['93.184.216.34/*' => Http::sequence()->push(['choices' => [['message' => ['content' => '<think>..</think>جواب النموذج']]]])->push('', 500)]);
        $this->as($u);
        $this->assertSame('جواب النموذج', $ask('كم متبقي لي من راتبي')->json('answer'));
        Http::assertSent(fn ($r) => ! str_contains($r->body(), '4050') && ! str_contains($r->body(), 'سالم'));
        $this->assertNotNull($ask('كم متبقي لي من راتبي')->json('notice'));
    }

    public function test_company_requests_reach_the_provider(): void
    {
        $this->get('subscription')->assertNotFound();
        $this->get('c/main/app.webmanifest')->assertOk()->assertJsonPath('start_url', '/c/main')->assertJsonPath('icons.0.src', '/icons/icon-192.png');
    }

    public function test_pages_open_in_both_languages(): void
    {
        $u = $this->worker('Salem', 'موظف', ['department' => 'Sales', 'number' => '77']);
        $hr = $this->worker('Mona', 'موظف موارد بشرية', ['number' => '78']);
        $this->as($u)->post('requests/advance', ['amount' => '900', 'monthly' => '300', 'body' => 'x']);
        $r = EmployeeRequest::withoutGlobalScopes()->sole();
        $this->as($this->admin)->post('messages', ['audience' => 'all', 'subject' => 'Hi', 'body' => 'x']);
        $m = Message::latest('id')->first();
        $this->post('letters', ['date' => '2026-12-20', 'recipient' => 'Bank', 'subject' => 'Letter', 'body' => 'x']);
        DB::table('branches')->update(['name' => 'Jeddah']);
        DB::table('settings')->where('key', 'company_name')->update(['value' => 'Co']);
        DB::table('users')->where('id', $this->admin->id)->update(['name' => 'Admin']);
        Employee::withoutGlobalScopes()->whereKey($u->employee->id)->update(['card_token' => str_repeat('a', 20), 'card_issued_on' => '2026-12-20']);
        config(['erp.files_path' => '/tmp']);
        DB::table('assistant_skills')->insert(['name' => 'Skill', 'keywords' => 'a', 'content' => 'b']);
        $pages = [
            [$u, ['me', 'me/card', 'requests', "requests/{$r->id}", "messages/{$m->id}", 'messages', 'messages?box=out', 'messages/create', 'chat', 'assistant', ...array_map(fn ($t) => "requests/create/$t", array_keys(EmployeeRequest::TYPES))]],
            [$hr, ['review', "requests/{$r->id}", 'emails', 'attendance', 'attendance/setup', 'attendance/summary']],
            [$this->admin, ['employees', 'employees/cards?ids[]='.$u->employee->id, 'settings', 'integrations', 'backup', 'templates', 'templates/'.LetterTemplate::value('id').'/edit', 'skills/'.DB::table('assistant_skills')->value('id').'/edit', 'letters', 'letters/create', 'letters/'.Letter::value('id').'/edit', 'users/create', 'users/'.$u->id.'/edit', 'employees/'.$u->employee->id, 'employees/'.$u->employee->id.'/edit', 'me', 'emails']],
        ];
        foreach (['ar', 'en'] as $locale) {
            foreach ($pages as [$user, $list]) {
                DB::table('users')->where('id', $user->id)->update(['locale' => $locale]);
                foreach ($list as $page) {
                    $html = $this->as($user)->get($page)->assertOk()->getContent();
                    if ($locale === 'en') {
                        $text = html_entity_decode(strip_tags(preg_replace(['~<script.*?</script>~s', '~<textarea.*?</textarea>~s'], '', $html)));
                        $this->assertDoesNotMatchRegularExpression('/[\x{0621}-\x{064A}]/u', str_replace(['العربية', 'المدير'], '', $text), $page);
                    }
                }
            }
        }
    }

    public function test_employee_photo_is_rewritten_and_seen_by_the_right_people(): void
    {
        $u = $this->worker('سالم');
        $id = $u->employee->id;
        $photo = fn ($n = 'p.jpg') => UploadedFile::fake()->image($n, 900, 700);
        $this->as($u)->post('me/photo', ['photo' => $photo()])->assertSessionHasNoErrors();
        $first = $u->employee()->first()->photo_id;
        $r = $this->get("photos/$id")->assertOk();
        $this->assertSame([600, 800], array_slice(getimagesizefromstring($r->getContent()), 0, 2));
        $this->get('me')->assertOk()->assertSee("/photos/$id?v=$first", false);
        // لا يغير صورة غيره، ولا يرفع ملفًا ليس صورة
        $this->post("employees/$id/photo", ['photo' => $photo()])->assertForbidden();
        $this->post('me/photo', ['photo' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;')])->assertSessionHasErrors('photo');
        // التغيير يحذف الملف القديم
        $this->as($this->admin)->post("employees/$id/photo", ['photo' => $photo('n.png')])->assertSessionHasNoErrors();
        $this->assertNull(StoredFile::find($first));
        $this->get('employees')->assertOk()->assertSee("/photos/$id?v=", false);

        // من ليس له حساب لا يرى صورته إلا الموارد البشرية في فرعه
        $this->post('employees', ['branch_id' => $this->a->id, 'number' => '77', 'name' => 'عامل', 'hired_on' => '2025-01-01', 'annual_leave' => '21'])->assertSessionHasNoErrors();
        $w = Employee::where('number', '77')->sole();
        $this->post("employees/{$w->id}/photo", ['photo' => $photo()])->assertSessionHasNoErrors();
        $this->get("photos/{$w->id}")->assertOk();
        $this->as($u)->get("photos/{$w->id}")->assertNotFound();
        $this->as($this->admin)->delete("employees/{$w->id}/photo")->assertSessionHasNoErrors();
        $this->get("photos/{$w->id}")->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get("photos/$id")->assertRedirect('login');
    }

    public function test_employee_card_is_issued_verified_and_revoked(): void
    {
        $u = $this->worker('سالم', 'موظف', ['job_title' => 'أمين مستودع', 'phone' => '0555000111']);
        $e = $u->employee;
        $this->as($u)->post('employees/cards', ['ids' => [$e->id]])->assertForbidden();
        $this->get('employees/cards?ids[]='.$e->id)->assertForbidden();
        $this->get('me/card')->assertNotFound();

        $this->as($this->admin)->post('employees/cards', [])->assertSessionHasErrors('ids');
        $this->get('employees/cards?ids[]='.$e->id)->assertNotFound();
        $this->post('employees/cards', ['ids' => [$e->id]])->assertRedirect(route('employees.cards', ['ids' => [$e->id]]));
        $token = $e->fresh()->card_token;
        $this->get('employees/cards?ids[]='.$e->id)->assertOk()->assertSee('سالم')->assertSee('data:image/svg+xml;base64,', false);
        $this->get('employees/cards?paper=card&ids[]='.$e->id)->assertOk()->assertSee('54mm 85.6mm');
        // إعادة الطباعة لا تبطل البطاقة، والرمز لا يظهر في سجل العمليات
        $this->post('employees/cards', ['ids' => [$e->id]]);
        $this->assertSame($token, $e->fresh()->card_token);
        $this->assertSame(0, DB::table('audit_logs')->whereLike('changes', "%$token%")->count());

        // بعد إصدارها يراها صاحبها، ولا يغير صورته بنفسه
        $this->as($u)->get('me/card')->assertOk()->assertSee('أمين مستودع');
        $this->post('me/photo', ['photo' => UploadedFile::fake()->image('p.jpg', 600, 800)])->assertForbidden();

        // صفحة التحقق بلا دخول، ولا تكشف بيانات خاصة
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get("c/main/card/$token")->assertOk()->assertSee('سالم')->assertDontSee('0555000111')->assertDontSee('3000');
        $this->get('c/main/card/'.str_repeat('a', 20))->assertNotFound()->assertDontSee('سالم');

        // البديلة توقف القديمة، وانتهاء الخدمة يوقفهما
        $this->as($this->admin)->post('employees/cards', ['ids' => [$e->id], 'replace' => 1]);
        $new = $e->fresh()->card_token;
        $this->get("c/main/card/$token")->assertNotFound();
        $this->get("c/main/card/$new")->assertOk();
        $e->fresh()->update(['left_on' => '2026-12-19']);
        $this->get("c/main/card/$new")->assertNotFound()->assertDontSee('سالم');
        $this->get("c/main/card/$new/photo")->assertNotFound();
        $this->post('employees/cards', ['ids' => [$e->id]])->assertNotFound();
    }

    public function test_chat_is_open_to_its_members_only_and_stored_encrypted(): void
    {
        [$x, $y] = [$this->worker('سالم'), $this->worker('خالد')];
        $z = $this->worker('عدني', 'موظف', ['branch_id' => $this->b->id]);
        $this->as($x)->get('chat')->assertOk()->assertSee('كل الشركة')->assertSee('فرع جدة')->assertDontSee('فرع عدن');
        $this->post('chat', ['user' => $x->id])->assertNotFound();
        $this->post('chat', ['user' => $y->id])->assertRedirect();
        $room = ChatRoom::where('type', 'direct')->sole();
        $m = $this->postJson("chat/{$room->id}/messages", ['text' => 'سر بيننا', 'file' => UploadedFile::fake()->image('كشف راتب.png', 50, 50)])->assertOk()->json('message');
        $this->assertTrue($m['file']['image']);
        $this->assertStringStartsWith("\x89PNG", $this->get($m['file']['url'])->assertOk()->assertHeader('Content-Type', 'image/png')->getContent());
        // لا نص ولا اسم ملف ولا محتواه مكشوف في القاعدة
        $this->assertStringNotContainsString('سر', DB::table('chat_messages')->value('content'));
        $f = DB::table('stored_files')->latest('id')->first();
        $this->assertSame('chat', $f->name);
        $this->assertStringNotContainsString('PNG', base64_decode($f->content));
        $this->assertSame(0, DB::table('audit_logs')->whereLike('subject_type', '%hat%')->count());

        // الطرف الثاني يرى العدد ثم الرسالة
        $this->as($y)->getJson('chat/unread')->assertJsonPath('chat', 1);
        $this->get("chat/{$room->id}")->assertOk()->assertSee('سر بيننا');
        $this->getJson('chat/unread')->assertJsonPath('chat', 0);
        $this->deleteJson("chat/{$room->id}/messages/{$m['id']}")->assertForbidden();

        // مدير النظام وغيره من غير الأعضاء: كأنها غير موجودة
        foreach ([$this->admin, $z] as $other) {
            $this->as($other)->get("chat/{$room->id}")->assertNotFound();
            $this->getJson("chat/{$room->id}/messages?after=0")->assertNotFound();
            $this->get($m['file']['url'])->assertNotFound();
            $this->postJson("chat/{$room->id}/messages", ['text' => 'x'])->assertNotFound();
        }
        $branch = ChatRoom::where('key', 'branch:'.$this->a->id)->sole();
        $this->as($this->admin)->get("chat/{$branch->id}")->assertNotFound();
        $this->as($z)->get("chat/{$branch->id}")->assertNotFound();

        // الحذف لكل الأعضاء، ومعه الملف
        $this->as($x)->deleteJson("chat/{$room->id}/messages/{$m['id']}")->assertOk();
        $this->assertNull(StoredFile::find($f->id));
        $this->as($y)->getJson("chat/{$room->id}/messages?after=0")->assertJsonPath('messages.0.deleted', true)->assertJsonPath('messages.0.text', '')->assertJsonPath('deleted.0', $m['id']);
    }

    public function test_branch_chat_follows_membership_and_hides_earlier_messages(): void
    {
        [$x, $y] = [$this->worker('سالم'), $this->worker('خالد')];
        $this->as($x)->get('chat')->assertOk();
        $room = ChatRoom::where('key', 'branch:'.$this->a->id)->sole();
        $first = $this->postJson("chat/{$room->id}/messages", ['text' => 'قديمة'])->assertOk()->json('message.id');
        $this->postJson("chat/{$room->id}/messages", ['text' => ''])->assertUnprocessable();
        $this->postJson("chat/{$room->id}/messages", ['file' => UploadedFile::fake()->create('a.exe', 5)])->assertUnprocessable();
        // من كان عضوًا عند الإرسال تصله ولو لم يفتح المحادثة من قبل
        $this->as($y)->getJson('chat/unread')->assertJsonPath('chat', 1);
        $new = $this->worker('جديد');
        $this->as($new)->getJson('chat/unread')->assertJsonPath('chat', 0);
        $this->get("chat/{$room->id}")->assertOk()->assertDontSee('قديمة');
        $this->getJson("chat/{$room->id}/messages?before=".($first + 1))->assertJsonCount(0, 'messages');
        $this->as($x)->postJson("chat/{$room->id}/messages", ['text' => 'بعدها'])->assertOk();
        $this->as($new)->getJson("chat/{$room->id}/messages?after=0")->assertJsonCount(1, 'messages');
        // الكتم يوقف العداد فقط
        $this->as($y)->post("chat/{$room->id}/mute", ['muted' => 1])->assertRedirect();
        $this->getJson('chat/unread')->assertJsonPath('chat', 0);
        // من انتقل إلى فرع آخر يخرج من محادثة فرعه السابق
        $y->branches()->sync([$this->b->id]);
        $y->employee->update(['branch_id' => $this->b->id]);
        $this->as($y)->get("chat/{$room->id}")->assertNotFound();
        // من توقف حسابه لا تُرسل إليه رسالة خاصة
        $this->as($x)->post('chat', ['user' => $new->id]);
        $direct = ChatRoom::where('type', 'direct')->sole();
        $new->update(['is_active' => false]);
        $this->as($x)->get("chat/{$direct->id}")->assertOk()->assertSee('حساب هذا الموظف موقوف.');
        $this->postJson("chat/{$direct->id}/messages", ['text' => 'x'])->assertUnprocessable();
    }

    public function test_every_screen_has_help_that_follows_permissions(): void
    {
        $quiet = ['brand', 'photo', 'requests.export', 'letters.export', 'messages.file', 'items.search', 'chat.unread', 'chat.file', 'offline.token', 'offline.data', 'chat.messages', 'import.template'];
        foreach (Route::getRoutes() as $r) {
            if (in_array('GET', $r->methods(), true) && in_array('account', $r->gatherMiddleware(), true) && ! in_array($r->getName(), $quiet, true)) {
                $this->assertNotNull(ScreenHelp::for($r->getName(), $this->admin), (string) $r->getName());
            }
        }
        // كل صلاحية مذكورة معرّفة فعلًا
        foreach (require resource_path('assistant/screens.php') as $key => $screen) {
            foreach ($screen[2] as [$permission]) {
                $this->assertTrue($permission === null || in_array($permission, Role::allPermissions(), true), "$key: $permission");
            }
        }
        $u = $this->worker('سالم', 'موظف موارد بشرية');
        $help = ScreenHelp::for('employees.index', $u);
        $this->assertContains(config('erp.permissions')['المستخدمون']['users.manage'], $help['cannot']);
        $this->assertSame([], ScreenHelp::for('employees.index', $this->admin)['cannot']);
        $this->as($u)->get('employees')->assertOk()->assertSee('ساعدني')->assertSee('خارج صلاحيتك');
    }
}
