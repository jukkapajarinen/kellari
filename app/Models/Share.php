<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A directory shared over one of SMB, NFS or DLNA.
 */
class Share extends Model
{
    public const PROTOCOLS = ['smb' => 'SMB', 'nfs' => 'NFS', 'dlna' => 'DLNA'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'path',
        'comment',
        'read_only',
        'smb_enabled',
        'smb_guest',
        'smb_valid_users',
        'nfs_enabled',
        'nfs_clients',
        'dlna_enabled',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'read_only' => 'boolean',
        'smb_enabled' => 'boolean',
        'smb_guest' => 'boolean',
        'nfs_enabled' => 'boolean',
        'dlna_enabled' => 'boolean',
    ];

    /**
     * Key of the protocol the folder is shared over, see PROTOCOLS.
     */
    public function getProtocolAttribute(): ?string
    {
        return collect(self::PROTOCOLS)->keys()->first(fn (string $protocol) => $this->{"{$protocol}_enabled"});
    }

    /**
     * Whether files can be added in the file browser. Read-only shares are
     * left alone, except DLNA ones: those are always read-only for players,
     * which says nothing about adding films to them here.
     */
    public function getAcceptsUploadsAttribute(): bool
    {
        return $this->dlna_enabled || ! $this->read_only;
    }

    /**
     * @return array<int, string>
     */
    public function smbValidUsersList(): array
    {
        return self::splitList($this->smb_valid_users);
    }

    /**
     * @return array<int, string>
     */
    public function nfsClientsList(): array
    {
        return self::splitList($this->nfs_clients);
    }

    /**
     * The filesystem this share's folder is on: the one with the deepest mount
     * point containing it. Pass unmounted volumes too, otherwise a share on a
     * missing drive would be taken to be on the system disk.
     *
     * @param  Collection<int, Volume>  $volumes
     */
    public function findVolume(Collection $volumes): ?Volume
    {
        return $volumes
            ->filter(fn (Volume $volume) => str_starts_with("{$this->path}/", rtrim($volume->mount_point, '/').'/'))
            ->sortByDesc(fn (Volume $volume) => strlen($volume->mount_point))
            ->first();
    }

    /**
     * Split a comma- or space-separated list from the share form.
     *
     * @return array<int, string>
     */
    public static function splitList(?string $value): array
    {
        return array_values(array_filter(preg_split('/[\s,]+/', (string) $value)));
    }
}
