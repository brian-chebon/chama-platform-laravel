<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Loans (SPEC §7): products, the loans themselves with their terms frozen at application, guarantors, the installment
| schedule and repayments. Money is integer cents (ADR 0003). Interest is income only when paid (ADR 0004), so what is
| still owed is read from loan_installments, not the ledger.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_products', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('interest_method', 16);
            // Per month, in basis points: 100 = 1% a month.
            $table->unsignedInteger('rate_bp');
            $table->unsignedSmallInteger('term_months');
            // How much a member may borrow as a multiple of their free savings, in basis points: 30000 = 3×.
            $table->unsignedInteger('savings_multiple_bp');
            // A processing fee is a fixed amount or a share of the principal, or nothing.
            $table->unsignedBigInteger('fee_minor')->nullable();
            $table->unsignedInteger('fee_bp')->nullable();
            // A one-time penalty on an installment still unpaid after the grace days, as a share of what is overdue.
            $table->unsignedInteger('penalty_bp')->default(0);
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->unsignedTinyInteger('guarantors_required')->default(0);
            $table->unsignedSmallInteger('min_membership_months')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['group_id', 'name']);
        });

        Schema::create('loans', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_id')->constrained('loan_products')->restrictOnDelete();
            $table->foreignUlid('member_id')->constrained('memberships')->restrictOnDelete();
            $table->unsignedBigInteger('principal_minor');
            // The product's terms on the day of application. Editing the product later never changes a loan.
            $table->string('interest_method', 16);
            $table->unsignedInteger('rate_bp');
            $table->unsignedSmallInteger('term_months');
            $table->unsignedBigInteger('fee_minor')->default(0);
            $table->unsignedInteger('penalty_bp')->default(0);
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->string('purpose')->nullable();
            $table->string('status', 16)->default('draft');
            // Who filled in the application: the borrower, or an official for them.
            $table->foreignUlid('applied_by')->constrained('memberships')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->date('disbursed_on')->nullable();
            $table->string('disbursement_method', 16)->nullable();
            $table->foreignUlid('disbursement_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignUlid('fee_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('repaid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'member_id', 'status']);
            $table->index(['group_id', 'status']);
        });

        Schema::create('loan_guarantors', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('guarantor_id')->constrained('memberships')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 16)->default('pending');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['loan_id', 'guarantor_id']);
            $table->index(['group_id', 'guarantor_id', 'status']);
        });

        Schema::create('loan_installments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('loan_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('due_on');
            $table->unsignedBigInteger('principal_minor');
            $table->unsignedBigInteger('interest_minor');
            $table->unsignedBigInteger('penalty_minor')->default(0);
            // Set once, by the penalty job: an installment is penalised at most once (SPEC §7).
            $table->date('penalty_charged_on')->nullable();
            $table->unsignedBigInteger('principal_paid_minor')->default(0);
            $table->unsignedBigInteger('interest_paid_minor')->default(0);
            $table->unsignedBigInteger('penalty_paid_minor')->default(0);
            $table->date('paid_on')->nullable();
            $table->timestamps();

            $table->unique(['loan_id', 'number']);
            $table->index(['group_id', 'due_on']);
        });

        Schema::create('loan_repayments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('loan_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('member_id')->constrained('memberships')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            // How the payment was split (SPEC §7): penalties, then interest, then principal.
            $table->unsignedBigInteger('penalty_minor');
            $table->unsignedBigInteger('interest_minor');
            $table->unsignedBigInteger('principal_minor');
            $table->string('method', 16);
            $table->date('received_on');
            // Money first held as an unmatched receipt (2900) and moved here later.
            $table->boolean('from_suspense')->default(false);
            $table->foreignUlid('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('recorded_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->index(['group_id', 'loan_id']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE loan_products ADD CONSTRAINT loan_products_one_fee CHECK (fee_minor IS NULL OR fee_bp IS NULL)');
            DB::statement('ALTER TABLE loan_products ADD CONSTRAINT loan_products_term CHECK (term_months BETWEEN 1 AND 60)');
            DB::statement('ALTER TABLE loans ADD CONSTRAINT loans_principal_positive CHECK (principal_minor > 0)');
            DB::statement('ALTER TABLE loans ADD CONSTRAINT loans_fee_below_principal CHECK (fee_minor < principal_minor)');
            DB::statement('ALTER TABLE loan_guarantors ADD CONSTRAINT loan_guarantors_amount_positive CHECK (amount_minor > 0)');
            DB::statement('ALTER TABLE loan_repayments ADD CONSTRAINT loan_repayments_split CHECK (amount_minor > 0 AND penalty_minor + interest_minor + principal_minor = amount_minor)');
            DB::statement('ALTER TABLE loan_installments ADD CONSTRAINT loan_installments_not_overpaid CHECK (principal_paid_minor <= principal_minor AND interest_paid_minor <= interest_minor AND penalty_paid_minor <= penalty_minor)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_repayments');
        Schema::dropIfExists('loan_installments');
        Schema::dropIfExists('loan_guarantors');
        Schema::dropIfExists('loans');
        Schema::dropIfExists('loan_products');
    }
};
