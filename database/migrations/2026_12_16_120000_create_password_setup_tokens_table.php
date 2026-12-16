<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per emailed "set your password" link.
     *
     *  - Only a SHA-256 hash of the token is stored. The token itself exists only in the email.
     *  - A link works once (used_at), until expires_at, and only while it has not been cancelled (revoked_at).
     *    Making a new link cancels the older unused ones.
     *  - Rows are a record and are kept after use or expiry. They are not history that must be protected, so
     *    deleting a user who never signed in also removes their link rows (CASCADE). The creator link is cleared
     *    (SET NULL) if that account is deleted later.
     *  - kind: 'emailed' is the link sent by email. 'fallback' is reserved for the one-student link (a later task).
     */
    public function up(): void
    {
        Schema::create('password_setup_tokens', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 20)->default('emailed');

            // 64 hex characters = SHA-256 of the token. The UNIQUE index is also the lookup index.
            $table->char('token_hash', 64)->unique();

            // dateTime, not timestamp: MariaDB gives a NOT NULL timestamp a hidden "ON UPDATE" default.
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'used_at', 'revoked_at']);
        });

        DB::statement("ALTER TABLE password_setup_tokens ADD CONSTRAINT password_setup_tokens_kind_known CHECK (kind IN ('emailed', 'fallback'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('password_setup_tokens');
    }
};
