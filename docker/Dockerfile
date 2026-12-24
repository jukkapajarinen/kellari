# Local development image. Not used for production: see "Install" in README.md.
#
# Same distribution and PHP packages as the machine Kellari is installed on.
FROM debian:trixie-slim

RUN apt-get update && apt-get install -y --no-install-recommends \
        php-cli php-sqlite3 php-mbstring php-xml php-curl php-zip \
        composer git unzip ca-certificates curl \
        acl sudo pwauth smartmontools util-linux ffmpeg \
    && rm -rf /var/lib/apt/lists/*

# Run as the host user, so files created in the mounted project stay theirs.
ARG UID=1000
ARG GID=1000
RUN groupadd --non-unique --gid "$GID" kellari \
    && useradd --non-unique --uid "$UID" --gid "$GID" --create-home kellari

# The Linux user to log in to the web app with: admin / admin.
RUN useradd --uid 2000 --groups sudo --shell /usr/sbin/nologin admin \
    && echo admin:admin | chpasswd

# The real sudo rules, for this user instead of www-data.
COPY deploy/sudoers /tmp/sudoers
RUN sed 's/^www-data /kellari /' /tmp/sudoers > /etc/sudoers.d/kellari \
    && chmod 0440 /etc/sudoers.d/kellari \
    && visudo -c \
    && rm /tmp/sudoers

COPY --chmod=0755 deploy/kellari-grant /usr/local/sbin/kellari-grant

# There is no Samba, NFS, DLNA or SFTP server in here, so reloading them does nothing.
COPY docker/reload-stub /usr/bin/smbcontrol
COPY docker/reload-stub /usr/sbin/exportfs
COPY docker/reload-stub /usr/bin/systemctl
COPY docker/entrypoint /usr/local/bin/entrypoint
RUN chmod 0755 /usr/bin/smbcontrol /usr/sbin/exportfs /usr/bin/systemctl /usr/local/bin/entrypoint

# Example folders to create shares in.
RUN install -d -o kellari -g kellari /srv/media /srv/backup

USER kellari
ENTRYPOINT ["entrypoint"]
