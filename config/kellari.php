<?php

$split = fn (string $value) => array_values(array_filter(array_map('trim', explode(',', $value))));

return [

    /*
    |--------------------------------------------------------------------------
    | Optional modules
    |--------------------------------------------------------------------------
    |
    | Kellari is a NAS first. The Bluetooth temperature sensors and the ONVIF
    | cameras are extras: when a module is off its pages, navigation, dashboard
    | cards and scheduled job are all hidden.
    |
    */

    'modules' => [
        'sensors' => (bool) env('KELLARI_SENSORS', false),
        'cameras' => (bool) env('KELLARI_CAMERAS', false),
    ],

    // A sensor or camera with nothing new for this many minutes is failing.
    'failing_after' => (int) env('KELLARI_FAILING_AFTER', 15),

    // What people did in Kellari, for the Logs page.
    'action_log' => storage_path('logs/actions.log'),

    /*
    |--------------------------------------------------------------------------
    | Login
    |--------------------------------------------------------------------------
    |
    | People log in with their Linux user and password. Only members of this
    | group are let in: whoever can log in controls every share, and accounts
    | made just for Samba shouldn't. The helper is what checks the password.
    |
    */

    'login' => [
        'group' => env('KELLARI_LOGIN_GROUP', 'sudo'),
        'helper' => env('KELLARI_LOGIN_HELPER', '/usr/sbin/pwauth'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage roots
    |--------------------------------------------------------------------------
    |
    | Shares may only point at directories inside one of these paths, so the
    | web UI can never be used to export /etc, /root or the app itself.
    |
    */

    'storage_roots' => $split(env('KELLARI_STORAGE_ROOTS', '/srv,/mnt,/media')),

    // Files deleted in Kellari stay in the trash for this many days. 0 keeps them until somebody empties it.
    'trash_days' => max(0, (int) env('KELLARI_TRASH_DAYS', 30)),

    /*
    |--------------------------------------------------------------------------
    | Storage inspection
    |--------------------------------------------------------------------------
    |
    | Filesystem types listed on the Storage page, and the command prefix used
    | to run smartctl. smartctl needs root, so by default it goes through
    | passwordless sudo (see deploy/sudoers in the repository).
    |
    */

    'filesystem_types' => $split(env('KELLARI_FILESYSTEM_TYPES', 'ext4,ext3,xfs,btrfs,zfs,f2fs,vfat,exfat,ntfs,ntfs3,fuseblk')),

    // Days between the self-tests that Kellari starts on every drive, 0 for none. The short one takes
    // some minutes, the long one reads the whole drive, which takes hours and makes it slower meanwhile.
    'smart_tests' => [
        'short' => max(0, (int) env('KELLARI_SMART_SHORT_DAYS', 7)),
        'long' => max(0, (int) env('KELLARI_SMART_LONG_DAYS', 0)),
    ],

    'smartctl' => explode(' ', env('KELLARI_SMARTCTL', 'sudo -n /usr/sbin/smartctl')),

    /*
    |--------------------------------------------------------------------------
    | Share configuration
    |--------------------------------------------------------------------------
    |
    | The app never edits /etc. It writes these files in its own storage
    | directory; smb.conf includes the Samba file and /etc/exports.d links to
    | the NFS one. minidlna can't include files, so its service is pointed at a
    | complete generated one (see deploy/minidlna-override.conf). After writing,
    | the reload command makes the daemon re-read them. Set a reload command to an empty string to skip that step.
    |
    */

    // The Linux user the web server runs as. Files in shares are read and
    // written as this user, whoever is connected.
    'user' => env('KELLARI_USER', 'www-data'),

    // Gives that user access to a folder when it is shared, see deploy/kellari-grant.
    'grant_command' => env('KELLARI_GRANT', 'sudo -n /usr/local/sbin/kellari-grant'),

    // Tells who is connected, see deploy/kellari-connections, and where that is kept.
    'connections_command' => env('KELLARI_CONNECTIONS', 'sudo -n /usr/local/sbin/kellari-connections'),
    'connections_log' => storage_path('logs/connections.json'),

    'samba' => [
        'config_path' => env('KELLARI_SAMBA_CONFIG', storage_path('app/nas/smb-shares.conf')),
        'reload_command' => env('KELLARI_SAMBA_RELOAD', 'sudo -n /usr/bin/smbcontrol smbd reload-config'),
    ],

    'nfs' => [
        'exports_path' => env('KELLARI_NFS_EXPORTS', storage_path('app/nas/kellari.exports')),
        'reload_command' => env('KELLARI_NFS_RELOAD', 'sudo -n /usr/sbin/exportfs -ra'),
    ],

    'dlna' => [
        'config_path' => env('KELLARI_DLNA_CONFIG', storage_path('app/nas/minidlna.conf')),
        // minidlna only reads its configuration when it starts.
        'reload_command' => env('KELLARI_DLNA_RELOAD', 'sudo -n /usr/bin/systemctl restart minidlna.service'),
        // The name TVs and players show.
        'name' => env('KELLARI_DLNA_NAME', env('APP_NAME', 'Kellari')),
    ],

    // Kellari's own SFTP server, see deploy/kellari-sftp.
    'sftp' => [
        'config_path' => env('KELLARI_SFTP_CONFIG', storage_path('app/nas/sftp-shares.conf')),
        'reload_command' => env('KELLARI_SFTP_RELOAD', 'sudo -n /usr/bin/systemctl restart kellari-sftp.service'),
        // Only shown; the server's is in /etc/ssh/kellari_sftp_config.
        'port' => (int) env('KELLARI_SFTP_PORT', 2222),
    ],

];
