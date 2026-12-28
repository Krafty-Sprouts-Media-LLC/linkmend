<?php

/**
 * Linkmend's four tables: the articles read, the posts they link to, each link, and each check of the site.
 *
 * @package Linkmend
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An article keeps its row after it goes while a link still leads to it, for the title it had in public.
        Schema::create('linkmend_items', function (Blueprint $table): void {
            $table->string('item_id', 26)->primary();
            $table->text('title');
            $table->text('url')->nullable();
            $table->string('language', 35);
            $table->string('revision_id', 26)->nullable();
            $table->boolean('public')->default(true);
            // Public, but too large for Teme to hand over, so its links aren't known.
            $table->boolean('unread')->default(false);
            $table->timestampTz('seen_at', 6)->index();
        });

        // What links lead to. Only posts for now; dead addresses join them with temecms/teme#1912.
        Schema::create('linkmend_addresses', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10);
            $table->string('target', 26);
            $table->string('state', 12)->default('unchecked')->index();
            $table->timestampTz('ignored_at')->nullable();
            $table->timestampTz('first_broken_at')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->unique(['kind', 'target']);
        });

        Schema::create('linkmend_links', function (Blueprint $table): void {
            $table->id();
            $table->string('item_id', 26)->index();
            $table->foreignId('address_id')->index()->constrained('linkmend_addresses')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('place', 10);
            $table->text('words');
            $table->text('before');
            $table->text('after');
        });

        Schema::create('linkmend_checks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->unsignedInteger('read')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->timestampTz('started_at', 6);
            $table->timestampTz('moved_at');
            $table->timestampTz('finished_at')->nullable();
        });
    }
};
