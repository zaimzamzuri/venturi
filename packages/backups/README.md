# Backups

Your shop's database (orders, customers, pages, products, settings, accounts) backed up every day or every week, with your pictures, the files you sell and the packages you uploaded. Backups are kept on this server and, when you set it up, copied somewhere else: S3-compatible storage or an SFTP server, sealed with your passphrase. You can restore any backup from Studio, and undo the restore.

## Set it up

1. Turn on **Backups** in Studio › Modules.
2. Pick how often: every day (the default) or every week. Pictures and files are backed up once a week by default, because they can be big.
3. Add a **passphrase**. Copies sent off-site, and sealed downloads, are locked with it (AES-256-GCM). Keep it in a password manager: a sealed copy can't be opened without it.
4. Pick where **off-site copies** go, fill in the fields for it, save, then press **Test the connection**. Venturi sends a small file, lists it, reads it back and deletes it, and tells you which step failed if one did.
5. Press **Back up now** once to see it work.

Backups are made by Venturi's worker (the cron line from the install guide). On PHP-FPM and LiteSpeed the site also runs them after a visitor's page is sent, so they still happen without the cron line.

## Where copies can go

- **Amazon S3**: leave the storage address empty, fill in the region (like `ap-southeast-1`), the bucket, and a key.
- **Cloudflare R2**: the storage address is `https://<account id>.r2.cloudflarestorage.com`, the region is `auto`.
- **Backblaze B2**: the storage address is the bucket's S3 endpoint, like `https://s3.us-west-004.backblazeb2.com`, and the region is the part after `s3.` (`us-west-004`).
- **Wasabi, DigitalOcean Spaces, MinIO** and other S3-compatible storage: their endpoint and region.
- **An SFTP server**: another server or a storage box. Use a password or a private key. Add the server's host key fingerprint (`SHA256:...`) so copies only ever go to that exact server.

Make a key that can only read, write, list and delete in that one bucket or folder. Only the newest copies are kept there (30 database copies and 8 picture-and-file copies, unless you change it).

## Restore

The owner can download, restore and delete backups. Admins can make backups and test the connection.

- **Database**: everything in the database goes back to how it was then. The database as it is now is saved first (its name ends in `before-restore`), so restoring that one undoes it. Venturi asks you to type RESTORE and your password first.
- **Pictures and files**: the files go back where they were, replacing files with the same name. Only pictures go back into `public/media`, and nothing goes outside the backup's folders.

An older backup is brought up to date as it goes back (the database changes of newer Venturi versions run on it).

### On a new server

The payment keys and other secrets Venturi saves are locked with the server's key (`APP_KEY` in `config.php`). A **sealed** copy (off-site, or a sealed download) carries that key inside it, behind your passphrase. So on a new server:

1. Install Venturi, turn on Backups, and fill in the same off-site settings and passphrase.
2. Under **Off-site copies**, press **Show the copies there**, then **Bring back** on the newest database copy and the newest pictures-and-files copy.
3. Restore the database copy, then sign in again with your account from the backup, and restore the pictures-and-files copy.

Venturi puts the old server's key into the new `config.php` for you (or shows you the line to paste, when `config.php` can't be written), so saved payment keys work at once. A backup that isn't sealed doesn't carry the key: after restoring one on another server, type the payment keys again, or copy the old server's `APP_KEY`.

You can also upload a backup file (a `.sql` or `.zip`, sealed `.enc` or not) under **Upload a backup**, up to the size your server takes.

## From the command line

```
php venturi backup             # a backup now (pictures and files when they're due)
php venturi backup --files     # with pictures and files
php venturi restore FILE --yes # put back a database .sql or a pictures-and-files .zip
```

## When a backup fails

The backup's line in Studio turns red with the reason, the error log gets it, the owner gets an email (once a day at most), and modules hear of it through the `backup.failed` hook. A failed daily database backup is tried once more later.

## How it works

The database is saved with `mysqldump` (or `mariadb-dump`) when the server has it, and the same way in PHP when it doesn't (some hosts block it). Pictures and files go in a zip. Sealed copies use AES-256-GCM in 1 MiB chunks, with a key made from your passphrase (PBKDF2-SHA256, 200,000 rounds): a copy that was changed, cut short or put back together in another order doesn't open. S3 requests are signed with AWS Signature Version 4 in plain PHP, and SFTP is curl's own. No library is needed.
