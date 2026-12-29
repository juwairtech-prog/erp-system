<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_rooms', function (Blueprint $t) {
            $t->id();
            $t->string('type', 10);
            // يمنع تكرار المحادثة: company أو branch:3 أو direct:5:9
            $t->string('key', 50)->unique();
            $t->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('chat_room_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            // النص واسم المرفق معًا، مشفران
            $t->longText('content')->nullable();
            $t->foreignId('file_id')->nullable()->constrained('stored_files')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->timestamp('deleted_at')->nullable();
            $t->index(['chat_room_id', 'id']);
        });
        Schema::create('chat_members', function (Blueprint $t) {
            $t->foreignId('chat_room_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            // من ينضم لاحقًا لا يرى ما كُتب قبله
            $t->unsignedBigInteger('from_id')->default(0);
            $t->unsignedBigInteger('read_id')->default(0);
            $t->boolean('muted')->default(false);
            $t->primary(['chat_room_id', 'user_id']);
            $t->index('user_id');
        });
    }

    public function down(): void
    {
        foreach (['chat_members', 'chat_messages', 'chat_rooms'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
