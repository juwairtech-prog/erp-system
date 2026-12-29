<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_entries', function (Blueprint $t) {
            $t->id();
            // يولّده الجهاز، فلا تُسجل العملية مرتين مهما أُعيد إرسالها
            $t->uuid('uid')->unique();
            $t->string('type', 10);
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('reference', 30);
            $t->dateTime('made_at');
            $t->json('payload');
            $t->string('status', 10);
            $t->string('message', 500)->nullable();
            $t->unsignedBigInteger('document_id')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['branch_id', 'status']);
            $t->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_entries');
    }
};
