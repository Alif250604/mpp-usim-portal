<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A phase the MPP groups event proposals into (20 Nov 2026). */
class ProposalPhase extends Model
{
    protected $primaryKey = 'phase_id';

    protected $fillable = ['name'];

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'phase_id', 'phase_id');
    }

    /** Next free "Phase N" name, for the Add phase button. */
    public static function nextName(): string
    {
        $n = self::count() + 1;
        while (self::where('name', 'Phase '.$n)->exists()) {
            $n++;
        }

        return 'Phase '.$n;
    }
}
