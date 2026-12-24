# Kellari

A small home NAS web app for a Debian/Ubuntu box. *Kellari* is Finnish for "cellar", the place where you keep your stuff.

- **Storage**: drives with SMART health, temperature, power-on time and bad sectors, plus all SMART attributes, SSD wear, logged errors and the last self-test; partitions, including whether encrypted (LUKS) ones are locked or unlocked; mounted filesystems with used and free space, and drives from `/etc/fstab` that aren't mounted. Always read from the system itself; only SMART data is kept for five minutes.
- **Shares**: SMB (Windows, macOS), NFS (Linux), DLNA (TVs, media players) and SFTP (FileZilla, WinSCP, phone apps) shares managed from the web UI. Each share uses one of these; add the folder again under another name to offer it over a second one. Kellari writes its own share files and reloads the services; it never edits `/etc`. Shares that were already set up on the machine are listed too, but can't be changed here. A red `!` marks a share that doesn't work, for example because its service isn't running or doesn't load Kellari's file yet.
- **Files**: browse the shares in the web browser, download files and upload new ones of any size. Uploads never overwrite a file. Nothing outside the shares can be opened, and hidden files are left out.
- **Updates**: the dashboard always says if packages are up to date, and lists the updates apt has. Kellari never installs them. To have apt refresh its lists every day, put `APT::Periodic::Update-Package-Lists "1";` in `/etc/apt/apt.conf.d/20auto-upgrades`.
- **System**: the machine, its load, memory and temperature, RAID arrays, the services of a NAS and whether they run, and the users with their groups and who may log in to Kellari. Only shown, never changed.
- **Logs**: who logged in, changed shares, sensors or cameras, and uploaded or downloaded files, and when. Kept in `storage/logs/actions.log`; the oldest actions are dropped after some ten thousand.
- **No database for storage or shares**: the share files are the only place where Kellari's shares are kept. The SQLite database is for sensors and cameras.
- **Extras (optional)**: Xiaomi Mi Bluetooth temperature/humidity sensors and ONVIF cameras, switched on with `KELLARI_SENSORS=true` / `KELLARI_CAMERAS=true`.

## Login

There are no separate web accounts: log in with a Linux user on the machine and its password. Only members of the `sudo` group are let in, because whoever can log in controls every share. Set `KELLARI_LOGIN_GROUP` in `.env` to use another group. To give someone access, run `sudo adduser <user> sudo`; to change a password, run `passwd`. root can't log in.

The password is checked by PAM through [pwauth](https://packages.debian.org/trixie/pwauth). If logging in fails with the right password, look in `storage/logs/laravel.log`.

Five wrong passwords for a name block it for a minute, and twenty from one address block that address for ten minutes. Failed logins are on the Logs page.

**Use HTTPS**, as `deploy/nginx.conf` does. Over plain HTTP the Linux password can be read by others on the network. Kellari is made for a home network: don't open it to the internet, use a VPN instead.

## Install (Debian 13 / Ubuntu 24.04)

```sh
sudo apt install nginx openssh-server php-fpm php-sqlite3 php-mbstring php-xml php-curl composer git \
                 acl pwauth smartmontools samba nfs-kernel-server minidlna
sudo git clone https://github.com/jukkapajarinen/kellari.git /opt/kellari
cd /opt/kellari
sudo composer install --no-dev --optimize-autoloader
sudo cp .env.example .env && sudo php artisan key:generate
sudo touch database/database.sqlite && sudo php artisan migrate --force
sudo chown -R www-data:www-data storage bootstrap/cache database

# Logs, sessions and the database are nobody else's business
sudo chmod -R o-rwx storage/logs storage/framework database .env && sudo chgrp www-data .env
```

Edit `.env`: set `APP_URL` and `KELLARI_STORAGE_ROOTS` (the folders that shares may live in, e.g. `/srv`).

Then install the files from [deploy/](deploy/):

```sh
# Root commands the app may run: smartctl, Samba and NFS reload, minidlna restart, and access to shared folders. Nothing else.
sudo visudo -cf deploy/sudoers && sudo install -m 0440 deploy/sudoers /etc/sudoers.d/kellari

# Makes shared folders readable and writable. If you changed KELLARI_STORAGE_ROOTS, change ROOTS in it too.
sudo install -m 0755 deploy/kellari-grant /usr/local/sbin/kellari-grant

# Samba: load the generated shares (append to the end of smb.conf)
cat deploy/smb.conf.snippet | sudo tee -a /etc/samba/smb.conf

# NFS: link the generated exports file
sudo ln -s /opt/kellari/storage/app/nas/kellari.exports /etc/exports.d/kellari.exports

# DLNA: run minidlna with the generated configuration
sudo install -D -m 0644 deploy/minidlna-override.conf /etc/systemd/system/minidlna.service.d/kellari.conf

# SFTP: Kellari's own server on port 2222, next to the normal SSH server. If you changed KELLARI_STORAGE_ROOTS, change ROOTS in it too.
sudo install -m 0755 deploy/kellari-sftp /usr/local/sbin/kellari-sftp
sudo install -m 0644 deploy/kellari_sftp_config /etc/ssh/kellari_sftp_config
sudo install -m 0644 deploy/kellari-sftp.service /etc/systemd/system/kellari-sftp.service
sudo systemctl daemon-reload
sudo systemctl enable kellari-sftp.service

# Web server (check the php-fpm socket version in the file first). The certificate is your own, so the
# browser warns once on each device. Put the names and the address you open Kellari with in subjectAltName.
sudo install -d -m 0700 /etc/ssl/kellari
sudo openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes -days 3650 -subj "/CN=$(hostname)" \
     -addext "subjectAltName=DNS:$(hostname),DNS:$(hostname).local,IP:$(hostname -I | cut -d' ' -f1)" \
     -keyout /etc/ssl/kellari/kellari.key -out /etc/ssl/kellari/kellari.crt
sudo cp deploy/nginx.conf /etc/nginx/sites-available/kellari
sudo ln -sf /etc/nginx/sites-available/kellari /etc/nginx/sites-enabled/default
sudo systemctl reload nginx

# Scheduler, every minute: reads sensors and cameras, and looks for package updates
sudo cp deploy/kellari-scheduler.service deploy/kellari-scheduler.timer /etc/systemd/system/
sudo systemctl enable --now kellari-scheduler.timer

# Write the (still empty) share files once, so the services find them
sudo -u www-data php artisan kellari:apply-shares
```

Samba users still need a Samba password: `sudo smbpasswd -a <user>` (the user must exist on the system).

When you share a folder, Kellari makes it readable and writable for the web server user, `www-data`, including everything already in it. It adds permissions (ACLs) and leaves owners and other permissions as they are. Everyone who connects over SMB or NFS uses the files as that user, so access is decided by the share's settings and not by who owns a file: a read-only share stays read-only, and an SMB share is only for its users. Files added in other ways get the same permissions; if some don't, press **Re-apply Config** on the Shares page.

Drives without Linux permissions (FAT, exFAT, NTFS) have to be mounted with the option `uid=www-data`.

Everyone who can log in to Kellari can download from every share, whatever its SMB users are, and upload to those that aren't read-only.

SFTP users log in with their Linux password, on port 2222, and see only the shares they may use, not the rest of the machine. A share without a list of users is for every user of the machine; press **Re-apply Config** after adding a new one. It is separate from the normal SSH server, which stays as it is. Unlike over SMB and NFS, everyone uses the files as themselves, so what they add belongs to them. Some SFTP programs also make new files writable for the owner only; others can then read, rename and delete such a file, but not edit it. The server stays off until a share uses SFTP. A change to the SFTP shares counts from the next connection.

DLNA has no passwords: everyone on the network can play what is in a DLNA share, even if the same folder is also in an SMB or NFS share with restricted access. minidlna runs as the `minidlna` user, which needs read access to the folders. It stays off until a share uses DLNA. Saving a change to the DLNA shares restarts it, which interrupts playback.

To stay safe, run `composer audit` now and then: it lists known security holes in the PHP packages. `composer update` fixes most of them.

## Development with Docker

```sh
docker compose up --build
```

Open http://localhost:8000 (`KELLARI_PORT=8080 docker compose up` to use another port). The first start creates `.env`, installs the Composer packages and migrates the SQLite database. The project folder is mounted, so code changes show on the next page load; restart after editing `.env`.

Log in as `admin` with password `admin`. This is a Linux user inside the container; your own Linux users don't exist there.

Run other commands the same way, e.g. `docker compose exec app php artisan kellari:check-storage`.

What differs from a real install:

- Drives are listed, but without SMART data, unless you start it with `docker compose -f compose.yaml -f compose.smart.yaml up -d app`. That gives the container more rights on your computer; list your own drives in `compose.smart.yaml` first. Encrypted partitions always show as locked, because the container can't see what is unlocked on the host, and the filesystems shown are the container's own mounts.
- Shares can be created under `/srv/media` and `/srv/backup`. The share files are written, but no file server runs.
- Bluetooth sensors can't be read.
- The scheduler is off, because the above would overwrite readings already in your database. Start it with `docker compose --profile scheduler up`.

If your user ID isn't 1000, build with `env UID=$(id -u) GID=$(id -g) docker compose build`.

## Commands

```sh
php artisan kellari:check-storage   # read disks and filesystems now and print them
php artisan kellari:apply-shares    # rewrite the Samba/NFS/DLNA/SFTP files, set permissions and reload the services
php artisan schedule:run            # what the timer runs every minute
```

## Author

- [Jukka Pajarinen](https://www.jukkapajarinen.com)

## [License](LICENSE.md)

Copyright (c) 2024 Jukka Pajarinen

Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated documentation files (the "Software"), to deal in the Software without restriction, including without limitation the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and to permit persons to whom the Software is furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
