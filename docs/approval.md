[← Handbook](README.md) · [Read on VoloWeb](https://voloweb.io/docs/approval/)

# Confirm site ownership

The self-hosted installer checks that you control the website folder. Your browser downloads a small file named `voloweb-approve.txt`. You do not need to type an installation key.

## Download your approval file

Open `https://verify.example.test/install.php` using your own domain. Wait for the hosting checks, then choose **Download approval file**. Keep this tab open. Use only the file from your own installer.

![The approval download and upload destination on the server check screen.](assets/screens/check.png)

## Upload beside install.php

Open File Manager or SFTP in a separate window. Choose the same folder that contains `install.php`. Upload the text file there without changing its name or contents.

| Installer address | Upload location |
| --- | --- |
| `/install.php` | `Document Root / voloweb-approve.txt` |
| `/credentials/install.php` | `Document Root / credentials / voloweb-approve.txt` |

![For a subfolder, the installer shows the extra folder in the upload destination.](assets/screens/folder.png)

## Continue in the same browser

Return to the original tab and choose **Continue to database**. The file works with this browser and site for up to 24 hours. The installer removes it when setup succeeds.

If the check fails, confirm cookies are enabled and check for an extra extension or a duplicate filename like `voloweb-approve (1).txt`. If you changed browsers before installing, download a fresh file from the new browser. If installation already started, keep the original browser, database and private path for recovery.

> **Managed cloud customers** can skip this procedure. Follow [Activate a cloud portal](cloud.md) in your client area.
