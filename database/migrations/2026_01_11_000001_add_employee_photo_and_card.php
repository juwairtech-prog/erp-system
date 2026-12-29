<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->foreignId('photo_id')->nullable()->constrained('stored_files')->nullOnDelete();
            $t->string('card_token', 40)->nullable()->unique();
            $t->date('card_issued_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->dropConstrainedForeignId('photo_id');
            $t->dropColumn(['card_token', 'card_issued_on']);
        });
    }
};
