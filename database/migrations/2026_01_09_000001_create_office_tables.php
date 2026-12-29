<?php

use App\Modules\Core\Models\Role;
use App\Modules\Core\Support\DefaultRoles;
use App\Modules\Office\Support\DefaultTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->time('starts_at');
            $t->time('ends_at');
            $t->unsignedSmallInteger('grace_minutes')->default(15);
            // أيام الراحة: 0 الأحد إلى 6 السبت
            $t->string('off_days', 20)->default('5');
            $t->boolean('counts_overtime')->default(false);
            $t->timestamps();
        });
        Schema::create('holidays', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $t->date('from_date');
            $t->date('to_date');
            $t->string('name', 80);
            $t->timestamps();
        });
        Schema::table('employees', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->unique()->after('branch_id')->constrained()->nullOnDelete();
            $t->foreignId('shift_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $t->string('device_code', 24)->nullable()->after('number');
            $t->string('email', 150)->nullable()->after('phone');
            $t->string('bank_name', 80)->nullable();
            $t->string('bank_account', 40)->nullable();
            $t->index(['device_code', 'branch_id']);
        });
        Schema::create('attendance_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->string('name', 80);
            $t->string('serial', 50)->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });
        // البصمات كما وصلت، لا تُعدّل ولا تُحذف
        Schema::create('attendance_punches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('attendance_device_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 24);
            $t->dateTime('punched_at');
            $t->unique(['branch_id', 'code', 'punched_at']);
            $t->index(['branch_id', 'punched_at']);
        });
        Schema::table('attendance_records', function (Blueprint $t) {
            // الغياب بعذر مقبول لا يُخصم
            $t->boolean('excused')->default(false)->after('absent');
            $t->string('source', 10)->default('manual')->after('overtime_hours');
        });

        Schema::create('stored_files', function (Blueprint $t) {
            $t->id();
            $t->string('disk', 10);
            $t->string('path', 120)->nullable();
            $t->string('name', 200);
            $t->string('mime', 100);
            $t->unsignedInteger('size');
            $t->longText('content')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index('disk');
        });
        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            // null رسالة من النظام نفسه
            $t->foreignId('sender_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('messages')->cascadeOnDelete();
            $t->string('audience', 200);
            $t->string('subject', 150);
            $t->text('body');
            $t->string('link', 200)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index('sender_id');
        });
        Schema::create('message_recipients', function (Blueprint $t) {
            $t->foreignId('message_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('read_at')->nullable();
            $t->primary(['message_id', 'user_id']);
            $t->index(['user_id', 'read_at']);
        });
        Schema::create('message_files', function (Blueprint $t) {
            $t->foreignId('message_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stored_file_id')->constrained()->cascadeOnDelete();
            $t->primary(['message_id', 'stored_file_id']);
        });
        Schema::create('outgoing_emails', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('to', 150);
            $t->string('subject', 200);
            $t->text('body');
            $t->string('attachments')->nullable();
            $t->string('error', 300)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('letter_templates', function (Blueprint $t) {
            $t->id();
            $t->string('type', 15);
            $t->string('name', 100);
            $t->text('body');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('employee_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->string('type', 15);
            $t->string('subject', 150);
            $t->json('data')->nullable();
            $t->text('body');
            $t->string('status', 10)->default('pending');
            $t->string('decision_note')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['branch_id', 'status']);
        });
        Schema::create('letters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->string('number', 30);
            $t->date('date');
            $t->string('recipient', 150);
            $t->string('subject', 150);
            $t->text('body');
            $t->string('signatory', 150)->nullable();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->unique(['branch_id', 'number']);
        });
        // ما يعلّمه مدير الشركة للمساعد
        Schema::create('assistant_skills', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('keywords', 300);
            $t->text('content');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('backup_runs', function (Blueprint $t) {
            $t->id();
            $t->string('disk', 10);
            $t->string('path', 120)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->string('error', 300)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        DefaultTemplates::install();
        if (Role::where('is_system', true)->exists()) {
            $this->permissions();
            $this->employees();
        }
    }

    private function permissions(): void
    {
        DefaultRoles::install();
        foreach (DefaultRoles::all() as $name => $r) {
            $new = array_intersect($r['permissions'], ['hr.requests', 'letters.manage', 'mail.send', 'messages.all']);
            $role = Role::where('name', $name)->where('is_system', false)->first();
            if ($new && $role) {
                $role->syncPermissions([...$role->permissions(), ...$new]);
            }
        }
    }

    /** كل مستخدم موظف، عدا مدير النظام. الربط بالاسم فقط إن كان الاسم وحيدًا في الجهتين. */
    private function employees(): void
    {
        $users = DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.is_system', false)->orderBy('u.id')->get(['u.id', 'u.name', 'u.created_at']);
        $next = (int) DB::table('employees')->selectRaw('MAX(CAST(number AS UNSIGNED)) as n')->value('n');
        foreach ($users as $u) {
            $same = DB::table('employees')->whereNull('user_id')->where('name', $u->name)->pluck('id');
            if ($same->count() === 1 && $users->where('name', $u->name)->count() === 1) {
                DB::table('employees')->where('id', $same[0])->update(['user_id' => $u->id]);

                continue;
            }
            $branch = DB::table('branch_user')->where('user_id', $u->id)->min('branch_id') ?? DB::table('branches')->orderBy('number')->value('id');
            if ($branch) {
                DB::table('employees')->insert(['branch_id' => $branch, 'user_id' => $u->id, 'number' => (string) ++$next, 'name' => $u->name, 'hired_on' => substr($u->created_at ?? now(), 0, 10), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        foreach (['backup_runs', 'assistant_skills', 'letters', 'employee_requests', 'letter_templates', 'outgoing_emails', 'message_files', 'message_recipients', 'messages', 'stored_files'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('attendance_records', fn (Blueprint $t) => $t->dropColumn(['excused', 'source']));
        Schema::dropIfExists('attendance_punches');
        Schema::dropIfExists('attendance_devices');
        Schema::table('employees', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_id');
            $t->dropConstrainedForeignId('shift_id');
            $t->dropIndex(['device_code', 'branch_id']);
            $t->dropColumn(['device_code', 'email', 'bank_name', 'bank_account']);
        });
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('shifts');
    }
};
