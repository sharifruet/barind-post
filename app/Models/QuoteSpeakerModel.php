<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * People quoted on photo cards, with the photo and crop to reuse on the next card.
 * `photo` is a file name in public/uploads/speakers/; focal_* and zoom are percentages.
 */
class QuoteSpeakerModel extends Model
{
    protected $table         = 'quote_speakers';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['name', 'title', 'photo', 'focal_x', 'focal_y', 'zoom', 'created_by'];
}
