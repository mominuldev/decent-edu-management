<?php

namespace App\Models\QuestionBank;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One question's place on a paper, with the marks that paper awards it. */
class QuestionPaperItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['question_paper_id', 'question_id', 'serial', 'marks_override'];

    protected function casts(): array
    {
        return ['marks_override' => 'decimal:2', 'serial' => 'integer'];
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(QuestionPaper::class, 'question_paper_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
