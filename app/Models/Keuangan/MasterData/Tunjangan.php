<?php

namespace App\Models\Keuangan\MasterData;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tunjangan extends Model
{
    use SoftDeletes;

    protected $table = 'allowances';

    protected $fillable = ['nama_tunjangan', 'jenis', 'nominal_default', 'otomatis'];

    protected $casts = [
        'nominal_default' => 'decimal:2',
        // true = berlaku untuk semua pegawai aktif tanpa dipasang satu per satu.
        'otomatis'        => 'boolean',
    ];
}