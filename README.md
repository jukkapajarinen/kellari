# Kellari

A small home NAS web app for Debian and Ubuntu. *Kellari* is Finnish for "cellar", the place where you keep your stuff.

- **Storage**: drives with SMART health and self-tests, partitions and free space
- **Shares**: SMB, NFS, DLNA and SFTP shares managed in the browser
- **Files**: browse, filter, sort, upload, download, rename and delete, with a trash
- **System**: load, memory, RAID, services, package updates, users and who is connected
- **Logs**: who did what in Kellari, and when
- **Extras**: Xiaomi Mi temperature sensors (`KELLARI_SENSORS=true`) and ONVIF cameras (`KELLARI_CAMERAS=true`)

A red `!` marks what needs attention: worn or full drives, broken RAID arrays, missing mounts and shares that don't work.

## Install (Debian 13 / Ubuntu 24.04)

```sh
sudo apt install nginx openssh-server php-fpm php-sqlite3 php-mbstring php-xml php-curl composer git \
                 acl pwauth smartmontools samba nfs-kernel-server minidlna iproute2
sudo git clone https://github.com/jukkapajarinen/kellari.git /opt/kellari
cd /opt/kellari
sudo composer install --no-dev --optimize-autoloader
sudo cp .env.example .env && sudo php artisan key:generate
sudo touch database/database.sqlite && sudo php artisan migrate --force
sudo chown -R www-data:www-data storage bootstrap/cache database
sudo chmod -R o-rwx storage/logs storage/framework database .env && sudo chgrp www-data .env
```

In `.env`, set `APP_URL` and `KELLARI_STORAGE_ROOTS`, the folders that shares may be in. If you change the roots, also change `ROOTS` in `deploy/kellari-grant` and `deploy/kellari-sftp`. Then:

```sh
# The few root commands Kellari may run
sudo visudo -cf deploy/sudoers && sudo install -m 0440 deploy/sudoers /etc/sudoers.d/kellari
sudo install -m 0755 deploy/kellari-grant deploy/kellari-connections deploy/kellari-sftp /usr/local/sbin/

# Samba, NFS, DLNA and SFTP: use the shares made in Kellari
cat deploy/smb.conf.snippet | sudo tee -a /etc/samba/smb.conf
sudo ln -s /opt/kellari/storage/app/nas/kellari.exports /etc/exports.d/kellari.exports
sudo install -D -m 0644 deploy/minidlna-override.conf /etc/systemd/system/minidlna.service.d/kellari.conf
sudo install -m 0644 deploy/kellari_sftp_config /etc/ssh/kellari_sftp_config
sudo install -m 0644 deploy/kellari-sftp.service deploy/kellari-scheduler.service deploy/kellari-scheduler.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable kellari-sftp.service
sudo systemctl enable --now kellari-scheduler.timer
sudo -u www-data php artisan kellari:apply-shares

# Web server, with a certificate of your own: browsers warn about it once.
# Check the PHP version in deploy/nginx.conf first (php -v).
sudo install -d -m 0700 /etc/ssl/kellari
sudo openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes -days 3650 -subj "/CN=$(hostname)" \
     -addext "subjectAltName=DNS:$(hostname),DNS:$(hostname).local,IP:$(hostname -I | cut -d' ' -f1)" \
     -keyout /etc/ssl/kellari/kellari.key -out /etc/ssl/kellari/kellari.crt
sudo cp deploy/nginx.conf /etc/nginx/sites-available/kellari
sudo ln -sf /etc/nginx/sites-available/kellari /etc/nginx/sites-enabled/default
sudo systemctl reload nginx
```

## Good to know

**Login**
- Log in with a Linux user in the `sudo` group and its password. `KELLARI_LOGIN_GROUP` changes the group. root can't log in.
- Everyone who can log in can use the files in every share.
- Kellari is for a home network. Don't open it to the internet, use a VPN.

**Shares**
- Sharing a folder gives `www-data` access to everything in it, by adding ACLs. Drives with FAT, exFAT or NTFS need the mount option `uid=www-data` instead.
- **SMB**: users need a Samba password, `sudo smbpasswd -a <user>`.
- **SFTP**: port 2222, with the Linux password. Users see only their shares.
- **DLNA**: no passwords, everyone on the network can play what is shared.
- After adding a Linux user, or if files can't be opened, press **Re-apply Config** on the Shares page.

**Trash**
- Files deleted in Kellari can be restored for 30 days (`KELLARI_TRASH_DAYS`) and take up space until then. They are in `.kellari-trash` in each share.
- Files deleted over SMB, NFS or SFTP are gone at once.

**Checks**
- Drives do a short self-test every week. Set `KELLARI_SMART_LONG_DAYS` for full ones, which take hours.
- Short visits can be missing from the connections, except over SFTP.
- Kellari shows package updates but never installs them. For daily checks, put `APT::Periodic::Update-Package-Lists "1";` in `/etc/apt/apt.conf.d/20auto-upgrades`.

All settings are in [.env.example](.env.example). If something fails, look in `storage/logs/laravel.log`.

## Development

```sh
docker compose up --build
```

Open http://localhost:8000 and log in as `admin` / `admin`. Share folders under `/srv`, which is `docker/volume` on your computer. No file servers or Bluetooth run in the container.

For real SMART data, list your drives in `compose.smart.yaml` and add `-f compose.yaml -f compose.smart.yaml`. For the scheduler, add `--profile scheduler`; it changes the readings in your database.

If your user ID isn't 1000, build with `env UID=$(id -u) GID=$(id -g) docker compose build`.

## Commands

```sh
php artisan kellari:check-storage   # print drives and filesystems
php artisan kellari:apply-shares    # write the share files again and reload the services
```

## Author

- [Jukka Pajarinen](https://www.jukkapajarinen.com)

## [License](LICENSE.md)

Copyright (c) 2024 Jukka Pajarinen

Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated documentation files (the "Software"), to deal in the Software without restriction, including without limitation the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and to permit persons to whom the Software is furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
