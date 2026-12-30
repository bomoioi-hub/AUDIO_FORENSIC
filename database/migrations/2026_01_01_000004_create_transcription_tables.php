<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transcriptions', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->foreignId('analysis_job_id')->nullable()->constrained();
            $t->string('engine', 50);
            $t->string('model', 50);
            $t->string('device', 20)->nullable();
            $t->string('language', 10)->nullable();
            $t->decimal('language_probability', 5, 4)->nullable();
            $t->decimal('processing_seconds', 12, 2)->nullable();
            $t->decimal('real_time_factor', 10, 4)->nullable();
            $t->json('parameters')->nullable();
            $t->longText('raw_result');
            $t->boolean('is_current')->default(true);
            $t->foreignId('validated_by')->nullable()->constrained('users');
            $t->timestamp('validated_at')->nullable();
            $t->timestamps();
            $t->index(['evidence_id', 'is_current']);
        });
        Schema::create('speakers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->foreignId('analysis_job_id')->nullable()->constrained();
            $t->unsignedSmallInteger('number');
            $t->string('original_label', 50);
            $t->string('label', 100);
            $t->string('color', 9);
            $t->string('identity_basis', 500)->nullable();
            $t->foreignId('validated_by')->nullable()->constrained('users');
            $t->foreignId('merged_into_id')->nullable()->constrained('speakers');
            $t->boolean('is_current')->default(true);
            $t->timestamps();
            $t->index(['evidence_id', 'is_current']);
        });
        Schema::create('speaker_segments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('speaker_id')->constrained();
            $t->decimal('start_time', 12, 3);
            $t->decimal('end_time', 12, 3);
            $t->boolean('is_overlap')->default(false);
            $t->timestamps();
            $t->index(['speaker_id', 'start_time']);
        });
        Schema::create('transcription_segments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transcription_id')->constrained();
            $t->foreignId('speaker_id')->nullable()->constrained();
            $t->decimal('start_time', 12, 3);
            $t->decimal('end_time', 12, 3);
            $t->string('kind', 20)->default('speech');
            $t->text('text');
            $t->text('raw_text')->nullable();
            $t->decimal('avg_logprob', 8, 4)->nullable();
            $t->decimal('no_speech_prob', 6, 4)->nullable();
            $t->boolean('is_edited')->default(false);
            $t->timestamps();
            $t->index(['transcription_id', 'start_time']);
            $t->fullText('text');
        });
        Schema::create('transcription_words', function (Blueprint $t) {
            $t->id();
            $t->foreignId('segment_id')->constrained('transcription_segments');
            $t->decimal('start_time', 12, 3);
            $t->decimal('end_time', 12, 3);
            $t->string('word', 150);
            $t->decimal('probability', 5, 4)->nullable();
            $t->index(['segment_id', 'start_time']);
        });
        Schema::create('transcription_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('segment_id')->constrained('transcription_segments');
            $t->foreignId('user_id')->constrained();
            $t->string('field', 30);
            $t->text('old_value')->nullable();
            $t->text('new_value')->nullable();
            $t->string('reason', 300)->nullable();
            $t->timestamps();
        });
        Schema::create('audio_annotations', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->foreignId('user_id')->constrained();
            $t->string('type', 40);
            $t->decimal('start_time', 12, 3);
            $t->decimal('end_time', 12, 3);
            $t->text('description');
            $t->string('attachment_path')->nullable();
            $t->string('attachment_name')->nullable();
            $t->string('status', 20)->default('draf');
            $t->foreignId('validated_by')->nullable()->constrained('users');
            $t->timestamp('validated_at')->nullable();
            $t->timestamp('withdrawn_at')->nullable();
            $t->timestamps();
            $t->index(['evidence_id', 'start_time']);
        });
        Schema::create('audio_bookmarks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->foreignId('user_id')->constrained();
            $t->decimal('time', 12, 3);
            $t->string('label', 150);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['audio_bookmarks', 'audio_annotations', 'transcription_revisions', 'transcription_words', 'transcription_segments', 'speaker_segments', 'speakers', 'transcriptions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
