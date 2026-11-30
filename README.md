# Marketing-websites
A multilingual website and lightweight PHP administration system for  restaurants. It includes restaurant information, a menu, reservation requests, and a recruitment application form.

## Features

- Detailed home, menu, about, access, online reservation, contact, and recruitment pages.
- Interface and menu content prepared for English, Japanese, Nepali, Korean, Vietnamese, and Chinese.
- JavaScript-driven site content, navigation, menu, opening hours, and language text.
- PHP reservation and job application endpoints with server-side validation and basic rate limiting.
- PHP admin area for handling reservations and applications, editing site/menu settings, and sending email notifications.
- Image and video assets for the hero section, gallery, and menu.

## Technology

- HTML, CSS, and browser JavaScript for the public-facing pages.
- PHP for the admin area, forms, data storage, and email functions.
- JSON files for editable site data and locally stored reservation/application records.
- SMTP settings are supported by the mailer; the supplied mail configuration has no SMTP password set.

## Entry points

- `index.html` — public home page and static-site entry point.
- `admin/index.php` — PHP admin sign-in page.
- `reserve.php` — reservation request endpoint.
- `apply.php` — job application endpoint.

## Run locally

The included `README.txt` documents a Windows/XAMPP setup. With PHP installed, open a terminal in the project root and start PHP's built-in development server:

```powershell
C:\xampp\php\php.exe -S 127.0.0.1:8000
```

Then visit `http://127.0.0.1:8000/`. The admin area is at `http://127.0.0.1:8000/admin/`.

Use a supported PHP installation with the extensions required by the project, including JSON and multibyte string support. The exact PHP minimum version is not declared in the supplied files; verify compatibility with your hosting provider before deployment. PHP's built-in server is for local development, not production hosting.

## Hosting

This project needs a web host that runs PHP and allows the application to write its JSON data files. The reservation and recruitment forms, admin panel, and email features will not work on GitHub Pages because Pages serves static files and does not execute PHP. For GitHub Pages, only a separately prepared static front end could be hosted; these PHP-backed features would need another backend service.

Before deploying, configure the mailer for your hosting environment, check filesystem permissions, use HTTPS, and follow the host's guidance for protecting application data and configuration files. The source archive uses `.htaccess` to block direct access to `admin/data`; confirm equivalent protection if the chosen host does not use Apache.


