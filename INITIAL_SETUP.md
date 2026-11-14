For a fresh Windows PC, use the same **Laragon setup** as your current computer.

| Program | Why you need it |
|---|---|
| **[Laragon](https://laragon.org/docs/install)** | Provides the local PHP and MySQL environment. Choose a package with **PHP 8.3 or newer** for this Laravel 13 application. |
| **[Composer 2](https://getcomposer.org/download/)** | Installs the application’s PHP dependencies. It may already be included with Laragon. |
| **[Node.js LTS](https://nodejs.org/en/download)** | Includes npm, which builds the interface’s CSS and JavaScript. Use a supported LTS version **22.12 or newer**. |
| **Web browser** | Microsoft Edge, already included with Windows, is enough. Chrome also works. |

The PHP requirement comes from [Laravel 13](https://laravel.com/framework/docs/deployment), and the Node requirement matches the project’s [Vite 8 build tools](https://v8.vite.dev/blog/announcing-vite8).

These are optional:

- **[Visual Studio Code](https://code.visualstudio.com/)** — for editing the program.
- **[ngrok](https://ngrok.com/download/windows)** — for creating a temporary public showcase link.
- **A database manager**, such as HeidiSQL — useful for importing and inspecting your MySQL backup.

Laragon may include several of these tools already. Open its terminal and check:

```powershell
php -v
composer -V
node -v
npm.cmd -v
mysql --version
```

Also enable PHP extensions needed by the application, particularly **PDO MySQL, cURL, Fileinfo, DOM/XML, SimpleXML, mbstring, OpenSSL, and GD**.

**To transfer your current system and records**, bring:

- The BIBMS project folder.
- An exported **MySQL database backup**.
- The uploaded files in **`storage/app/private`**.
- Your existing **`.env`**, especially its original **`APP_KEY`**.

Keep that original `APP_KEY` when transferring existing records—it is needed to decrypt saved health notes and appointment reasons.

After copying the project, you’ll install its dependencies, configure/import the database, and build the frontend. The regular startup steps in `START_UP.md` apply after that initial setup.