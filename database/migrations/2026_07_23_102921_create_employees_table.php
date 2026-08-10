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
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->onDelete('cascade');

            // Employee identification
            $table->string('employee_uid')->unique(); // branch-unique employee ID
            $table->string('name');
            $table->string('name_bn')->nullable();

            // Teaching vs. non-teaching. One table, because subject_teacher, routines,
            // attendance, class_teacher_configs and payroll all key off employees.id — the
            // separation users see (Teachers vs Staff) is drawn here, not by splitting the table.
            $table->enum('employee_type', ['teacher', 'staff'])->default('staff');

            // The login this person signs in with, if they have one.
            //
            // Without this column the two halves of a teacher never met: "Teacher" was a seeded
            // role and teachers were assigned to subjects, routines and classes, but nothing could
            // resolve an Employee from the authenticated user. So there was no "my classes", and —
            // worse — no way to express "only your own": anyone holding attendance.manage could
            // mark any class, and examinations.manage could overwrite marks for subjects they do
            // not teach.
            //
            // Unique, because one login is one person. Nulled rather than cascaded on delete: an
            // employment record outlives the account used to sign in, and payroll still points here.
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();

            // Job details
            $table->foreignId('designation_id')->constrained('designations')->onDelete('restrict');
            $table->foreignId('hr_section_id')->nullable()->constrained('hr_sections')->onDelete('restrict');
            // Teacher-only in practice; nullable here and enforced per-type in the FormRequest.
            $table->string('education')->nullable();
            $table->boolean('is_department_head')->default(false);
            // Basis for payroll generation.
            $table->decimal('monthly_salary', 12, 2)->nullable();

            // Personal details
            $table->enum('sex', ['male', 'female', 'other']);
            $table->string('religion')->nullable();
            $table->string('blood_group')->nullable();
            $table->date('dob')->nullable();
            $table->string('mobile')->nullable();
            $table->string('email')->nullable();
            $table->string('nid')->nullable();

            // Address and photo
            $table->string('photo_path')->nullable();
            $table->text('present_address')->nullable();
            $table->text('permanent_address')->nullable();

            // Employment details
            $table->date('joining_date');
            $table->date('leaving_date')->nullable();
            $table->enum('employment_type', ['permanent', 'contract', 'temporary'])->default('permanent');
            $table->enum('status', ['active', 'resigned', 'terminated', 'retired'])->default('active');

            // Educational qualifications (can be JSON or separate table)
            $table->json('qualifications')->nullable();

            // Audit
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->softDeletes();
            $table->timestamps();

            // Indexes
            $table->index(['branch_id', 'status']);
            $table->index(['branch_id', 'employee_type', 'status']);
            $table->unique(['branch_id', 'employee_uid']);
            $table->index(['branch_id', 'mobile']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
