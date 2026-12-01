<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplaintAttachment extends Model
{
    use HasUuids;

    protected $table = 'complaint_attachments';

    // Storage locations and uploader IDs are backend-only metadata. Keep
    // them available to authorization/storage code without serializing them
    // in API responses.
    protected $hidden = [
        'file_path',
        'uploaded_by',
    ];

    protected $fillable = [
        'complaint_id',
        'uploaded_by',
        'file_path',
        'file_name',
        'mime_type',
        'file_size',
    ];

    public function complaint(): BelongsTo {
        return $this->belongsTo(Complaint::class, 'complaint_id');
    }

    public function uploader(): BelongsTo{
        return $this->belongsTo(Profile::class, 'uploaded_by');
    }

    public $timestamps = false;
}
