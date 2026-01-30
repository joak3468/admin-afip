<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            if (!Schema::hasColumn('invoices','period_from')) $t->date('period_from')->nullable()->after('issued_at');
            if (!Schema::hasColumn('invoices','period_to'))   $t->date('period_to')->nullable()->after('period_from');
            if (!Schema::hasColumn('invoices','due_at'))      $t->date('due_at')->nullable()->after('period_to');
            if (!Schema::hasColumn('invoices','concept'))     $t->unsignedTinyInteger('concept')->default( config('einvoice.default_concept', 2) )->after('due_at'); // 1=Prod,2=Serv,3=Mixto
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            //
        });
    }
};
