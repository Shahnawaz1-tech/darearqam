<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kutub Khana: books, their numbered copies, lending, and who runs the library. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_books', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->string('author', 150)->nullable();
            $table->string('category', 100)->nullable();
            $table->string('language', 50)->nullable();
            $table->string('publisher', 150)->nullable();
            $table->string('shelf', 50)->nullable();
            $table->string('created_by_name')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'title']);
        });

        Schema::create('library_copies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('book_id')->constrained('library_books')->restrictOnDelete();
            $table->string('number', 30);
            // available, lost or withdrawn. Whether it is lent comes from the loans.
            $table->string('status', 12)->default('available');
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
        });

        Schema::create('library_loans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('copy_id')->constrained('library_copies')->restrictOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('borrower_name');
            $table->date('borrowed_on');
            $table->date('due_on');
            $table->date('returned_on')->nullable();
            // returned or lost, once the loan is closed.
            $table->string('outcome', 10)->nullable();
            // The copy while it is out, empty afterwards: one borrower at a time.
            $table->unsignedBigInteger('open_key')->nullable();
            $table->string('issued_by_name')->nullable();
            $table->string('closed_by_name')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'open_key']);
            $table->index(['tenant_id', 'returned_on', 'due_on']);
            $table->index(['tenant_id', 'student_id']);
            $table->index(['tenant_id', 'user_id']);
        });

        Schema::create('library_librarians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('named_by_name')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_librarians');
        Schema::dropIfExists('library_loans');
        Schema::dropIfExists('library_copies');
        Schema::dropIfExists('library_books');
    }
};
