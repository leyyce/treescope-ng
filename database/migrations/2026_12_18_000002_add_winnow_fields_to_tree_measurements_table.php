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
        Schema::table('tree_measurements', function (Blueprint $table) {
            $table->boolean('step_length_measured')->default(false);
            $table->uuid('winnow_submission_id')->nullable()->index();
            $table->string('validation_status')->default('unsubmitted')->index();
            $table->double('confidence_score')->nullable();
            $table->timestampTz('winnow_status_updated_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tree_measurements', function (Blueprint $table) {
            $table->dropIndex(['winnow_submission_id']);
            $table->dropIndex(['validation_status']);
            $table->dropColumn([
                'step_length_measured',
                'winnow_submission_id',
                'validation_status',
                'confidence_score',
                'winnow_status_updated_at',
            ]);
        });
    }
};
