# Going online: nsubeb.org on the InterServer VPS

First written 22 December 2026 for the demo. The code comes from a private GitHub repository. The database and the
private files are sent once, straight from the development computer to the server, and never go to GitHub. Secrets
(.env) are typed on the server only.

What runs where:

| Part | Where |
|---|---|
| Code | GitHub, private repository, branch `main` |
| Web server | the VPS: nginx (or the web server already there), PHP 8.2 FPM |
| Database | the VPS: MariaDB or MySQL, database `nsubeb`, its own user |
| Pictures | Cloudinary (keys in .env), with a copy on the server |
| Videos | Bunny Stream (keys in .env) |
| Address and HTTPS | Cloudflare in front (proxied), a Cloudflare origin certificate on the server |

## 1. GitHub (on the development computer)

1. On github.com, create a **private** repository, for example `nsubeb-portal`, with no README.
2. In a terminal on the development computer:

```
cd C:\xampp\htdocs\NSUBEB\NSUBEB\portal
git config --global --add safe.directory C:/xampp/htdocs/NSUBEB/NSUBEB/portal
git remote add origin https://github.com/YOUR-ACCOUNT/nsubeb-portal.git
git push -u origin main
```

Git opens a browser window to sign in to GitHub the first time.

## 2. Cloudflare and Dynadot

1. Cloudflare: Add a site, `nsubeb.org`, Free plan. Cloudflare shows two name servers.
2. Dynadot: My Domains, nsubeb.org, Name Servers, Custom name servers: put the two Cloudflare name servers. It takes
   from minutes to a few hours.
3. Cloudflare DNS:
   - `A`, name `@`, the VPS IP address, proxied (orange cloud).
   - `CNAME`, name `www`, target `nsubeb.org`, proxied.
4. Cloudflare SSL/TLS: mode **Full (strict)**. SSL/TLS, Origin Server, Create certificate (RSA, 15 years) for
   `nsubeb.org` and `*.nsubeb.org`. Keep the certificate and the private key for step 4.

## 3. The server (as root)

Check what is there first:

```
cat /etc/os-release | head -2; nginx -v; apache2 -v 2>/dev/null || httpd -v 2>/dev/null; php -v | head -1; ls /etc/php 2>/dev/null; mysql --version; command -v composer; free -h | head -2; df -h / | tail -1
```

Then, on Ubuntu or Debian, install what is missing (the other app on the server keeps working):

```
apt update
apt install -y nginx mariadb-server git unzip
apt install -y php8.2-fpm php8.2-cli php8.2-mysql php8.2-mbstring php8.2-xml php8.2-curl php8.2-zip php8.2-gd php8.2-intl php8.2-bcmath
```

(If PHP 8.2 is not offered, add the `ppa:ondrej/php` repository first. Composer: https://getcomposer.org/download/.)

A user of its own for the portal, and the database:

```
adduser --disabled-password --gecos "" nsubeb
mysql -e "CREATE DATABASE nsubeb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER 'nsubeb'@'localhost' IDENTIFIED BY 'A-LONG-NEW-PASSWORD'; GRANT ALL ON nsubeb.* TO 'nsubeb'@'localhost';"
```

## 4. Code, files and settings (as the user nsubeb)

```
su - nsubeb
ssh-keygen -t ed25519 -N "" -f ~/.ssh/id_ed25519 && cat ~/.ssh/id_ed25519.pub
```

Put that line in GitHub: the repository, Settings, Deploy keys, Add deploy key (read only). Then:

```
git clone git@github.com:YOUR-ACCOUNT/nsubeb-portal.git ~/portal
cd ~/portal
composer install --no-dev --optimize-autoloader --no-interaction
mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache ../backups
cp .env.example .env
nano .env
```

In .env, fill in the values (names are in .env.example):

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://nsubeb.org`, `APP_HOSTS=nsubeb.org,www.nsubeb.org`
- `APP_KEY`: the **same** value as on the development computer (encrypted data and the copy of the database depend on it)
- `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=nsubeb`, `DB_USERNAME=nsubeb`, `DB_PASSWORD=` the new password
- `CACHE_STORE=file`, `SESSION_DRIVER=file`, `QUEUE_CONNECTION=sync`
- Bunny, Cloudinary and Brevo keys: the same as on the development computer
- `APP_NAME` and the other names as on the development computer

The database password for the update script, so it is never typed on a command line:

```
printf '[client]\nuser=nsubeb\npassword=A-LONG-NEW-PASSWORD\n' > ~/.my.cnf && chmod 600 ~/.my.cnf
```

## 5. Database and private files (once)

From the development computer (PowerShell), send the two files the portal made in `storage\golive`:

```
scp C:\xampp\htdocs\NSUBEB\NSUBEB\portal\storage\golive\nsubeb-db.sql.gz C:\xampp\htdocs\NSUBEB\NSUBEB\portal\storage\golive\nsubeb-files.tar.gz root@VPS-IP:/home/nsubeb/
```

On the server, as nsubeb:

```
cd ~/portal
zcat ~/nsubeb-db.sql.gz | mysql nsubeb
tar -xzf ~/nsubeb-files.tar.gz -C storage/app/private
php artisan migrate --force
php artisan config:cache && php artisan view:cache
```

## 6. nginx (as root)

Save the Cloudflare origin certificate as `/etc/ssl/nsubeb.org.pem` and the key as `/etc/ssl/nsubeb.org.key`
(`chmod 600` the key). A PHP pool of its own, so the portal runs as nsubeb: copy
`/etc/php/8.2/fpm/pool.d/www.conf` to `nsubeb.conf`, change `[www]` to `[nsubeb]`, `user`/`group` to `nsubeb`,
`listen = /run/php/nsubeb.sock`, `listen.owner = www-data`, and set in it:

```
php_admin_value[upload_max_filesize] = 64M
php_admin_value[post_max_size] = 64M
php_admin_value[memory_limit] = 512M
php_admin_value[max_execution_time] = 300
```

`/etc/nginx/sites-available/nsubeb.org`:

```
server {
    listen 80;
    server_name nsubeb.org www.nsubeb.org;
    return 301 https://nsubeb.org$request_uri;
}
server {
    listen 443 ssl http2;
    server_name nsubeb.org www.nsubeb.org;
    ssl_certificate /etc/ssl/nsubeb.org.pem;
    ssl_certificate_key /etc/ssl/nsubeb.org.key;
    if ($host = www.nsubeb.org) { return 301 https://nsubeb.org$request_uri; }

    root /home/nsubeb/portal/public;
    index index.php;
    client_max_body_size 64m;

    # The real address of each visitor, behind Cloudflare (sign-in limits count per visitor).
    # The ranges are those published at https://www.cloudflare.com/ips/
    set_real_ip_from 173.245.48.0/20; set_real_ip_from 103.21.244.0/22; set_real_ip_from 103.22.200.0/22;
    set_real_ip_from 103.31.4.0/22; set_real_ip_from 141.101.64.0/18; set_real_ip_from 108.162.192.0/18;
    set_real_ip_from 190.93.240.0/20; set_real_ip_from 188.114.96.0/20; set_real_ip_from 197.234.240.0/22;
    set_real_ip_from 198.41.128.0/17; set_real_ip_from 162.158.0.0/15; set_real_ip_from 104.16.0.0/13;
    set_real_ip_from 104.24.0.0/14; set_real_ip_from 172.64.0.0/13; set_real_ip_from 131.0.72.0/22;
    real_ip_header CF-Connecting-IP;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/nsubeb.sock;
        fastcgi_read_timeout 300;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

```
chmod 711 /home/nsubeb
ln -s /etc/nginx/sites-available/nsubeb.org /etc/nginx/sites-enabled/
nginx -t && systemctl reload nginx && systemctl restart php8.2-fpm
```

If the VPS already uses Apache for the other app on ports 80 and 443, do not add nginx: tell the developer, and an
Apache site file is written instead.

## 7. After it is live

- Open https://nsubeb.org and https://nsubeb.org/login. Sign in with a demo account.
- Bunny: in the video library, the webhook URL becomes `https://nsubeb.org/webhooks/video`, so new uploads report "ready" by themselves.
- Later updates: commit and push on the development computer, then on the server as nsubeb:
  `cd ~/portal && bash tools/server-update.sh` (it copies the database first).
- Before real data: change every demo password, remove the sample people (`php artisan nsubeb:sample-purge`),
  and replace the test Cloudinary and Bunny accounts with the Board's own.
