<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('users')->where('role', 'frontdesk')->where('email', 'pendaftaran@demo.test')->update(['role' => 'registration']);

        // The named replacement account is retained; audit/visit records are independent and remain untouched.
        DB::table('users')->where('role', 'frontdesk')->where('email', '!=', 'pendaftaran@demo.test')->delete();
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'registration')->where('email', 'pendaftaran@demo.test')->update(['role' => 'frontdesk']);
    }
};
