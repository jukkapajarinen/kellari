<?php

namespace App\Nas;

use Illuminate\Support\Collection;

/**
 * A directory shared over one of SMB, NFS, DLNA or SFTP, as found in the
 * configuration of those services. See App\Services\Shares.
 */
class Share
{
    public const MEDIA = ['V' => 'Videos', 'A' => 'Music', 'P' => 'Pictures'];

    public const PROTOCOLS = ['smb' => 'SMB', 'nfs' => 'NFS', 'dlna' => 'DLNA', 'sftp' => 'SFTP'];

    /**
     * Identifies the share in links and forms.
     */
    public string $id {
        get => md5(($this->managed ? 'kellari' : 'system').":{$this->protocol}:".mb_strtolower($this->name).":{$this->path}");
    }

    /**
     * Whether files can be added in the file browser. Read-only shares are
     * left alone, except DLNA ones: those are always read-only for players,
     * which says nothing about adding films to them here.
     */
    public bool $accepts_uploads {
        get => $this->protocol === 'dlna' || ! $this->read_only;
    }

    /**
     * Who can connect, for display.
     */
    public string $access {
        get => match ($this->protocol) {
            'smb' => $this->smb_guest ? 'Guests' : ($this->smb_valid_users ?: 'Any Samba user'),
            'nfs' => (string) $this->nfs_clients,
            'sftp' => $this->sftp_users ?: 'Any user',
            'dlna' => 'Everyone'.($this->dlna_media ? ' ('.mb_strtolower(implode(', ', array_intersect_key(self::MEDIA, array_flip(str_split($this->dlna_media))))).')' : ''),
        };
    }

    /**
     * The filesystem the folder is on, where a page needs it.
     */
    public ?Volume $volume = null;

    /**
     * What keeps the share from working, see App\Services\ShareStatus.
     */
    public ?string $problem = null;

    /**
     * @param  string  $protocol  key of PROTOCOLS
     * @param  string|null  $dlna_media  keys of MEDIA that players see, null for all
     * @param  bool  $managed  made in Kellari; others are only shown, never changed
     */
    public function __construct(
        public readonly string $name,
        public readonly string $path,
        public readonly string $protocol,
        public readonly ?string $comment = null,
        public readonly bool $read_only = false,
        public readonly bool $smb_guest = false,
        public readonly ?string $smb_valid_users = null,
        public readonly ?string $nfs_clients = null,
        public readonly ?string $dlna_media = null,
        public readonly ?string $sftp_users = null,
        public readonly bool $managed = true,
    ) {
    }

    /**
     * What to connect to from another device.
     */
    public function address(string $host): string
    {
        return match ($this->protocol) {
            'smb' => "smb://{$host}/".rawurlencode($this->name),
            'nfs' => "{$host}:{$this->path}",
            'dlna' => 'DLNA: '.config('kellari.dlna.name'),
            'sftp' => "sftp://{$host}:".config('kellari.sftp.port').'/'.rawurlencode($this->name),
        };
    }

    /**
     * What Kellari notes down about its own shares, for the constructor.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'path' => $this->path,
            'protocol' => $this->protocol,
            'comment' => $this->comment,
            'read_only' => $this->read_only,
            'smb_guest' => $this->smb_guest,
            'smb_valid_users' => $this->smb_valid_users,
            'nfs_clients' => $this->nfs_clients,
            'dlna_media' => $this->dlna_media,
            'sftp_users' => $this->sftp_users,
        ];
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
