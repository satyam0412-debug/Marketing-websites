MASALA HOUSE - STANDARD PLAN SAMPLE

LOCAL TEST (Windows)
  1. Open this folder in a terminal.
  2. Run:  C:\xampp\php\php.exe -S 127.0.0.1:8000
  3. Site:   http://127.0.0.1:8000/
     Admin:  http://127.0.0.1:8000/admin/   (password is in admin/config.php)

PAGES (5): index.html, menu.html, about.html, access.html, contact.html
LANGUAGES: English, Japanese, Nepali, Korean, Vietnamese, Chinese (UI text in i18n.js, menu text in the admin)

BEFORE HANDING OVER
  - Change the password in admin/config.php.
  - Set monthly_update_limit in admin/config.php (Standard = 4, 0 = unlimited).
  - In the admin, fill in: reservation link, Instagram, LINE, website address, Google Analytics ID.
  - Replace YOUR-DOMAIN.example in sitemap.xml and robots.txt with the real domain.
  - Replace assets/og.jpg with a real photo (1200x630) for social sharing.
  - Optional: put a photo in assets/ and set "heroImage": "assets/your-photo.jpg" in site-config.js.
  - Upload everything to a server with PHP. Make the site folder and /assets writable.
