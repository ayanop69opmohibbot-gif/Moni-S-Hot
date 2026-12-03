# Moni's Hot — PHP + MySQL Version

Ye project pehle HTML/CSS/JS + Supabase/Node par tha. Ab iska backend **PHP** hai aur database **MySQL** hai.
Website ka UI (design) bilkul wahi hai — sirf data layer badla gaya hai.

---

## Kya kya kaam karta hai

- **Products:** admin panel se add, edit, delete, image upload, best-seller badge, hide/show.
- **Categories:** add, edit, delete aur category ki cover image upload.
- **Login / Logout:** customer login, signup, admin login, dono ke logout (PHP sessions).
- **Add to cart:** cart page, quantity +/-, remove, total, checkout.
- **Orders:** place order, order tracking, admin se status change / delete / CSV export.
- **Messages:** contact form ka message admin panel me.
- **Customers:** registered users aur unke orders.
- **Backup / Reset:** admin se JSON backup aur default menu reset.

---

## Setup (XAMPP par)

1. **XAMPP install karo** (Apache + MySQL + PHP).
2. Is folder ko yahan copy karo:
   `C:\xampp\htdocs\monis-hot`
3. XAMPP Control Panel se **Apache** aur **MySQL** start karo.
4. Agar apka MySQL password set hai to `api/config.php` khol kar user/password badal do.
   Default (XAMPP): user `root`, password khali, database name `monis_hot`.
5. Browser me kholo:
   `http://localhost/monis-hot/install.php`
   Ye database, tables, demo products aur admin account bana dega.
6. Website: `http://localhost/monis-hot/index.html`
7. Admin login: `http://localhost/monis-hot/login.html`

   - **Username:** `admin`
   - **Password:** `admin123`
   - Username me `@` na ho to site usay admin login samajhti hai.
   - Login ke baad **Settings** se password zaroor change karo.

8. Install ke baad `install.php` delete kar dena behtar hai.
   (Dobara install karna ho to `uploads/.installed` file delete karo.)

### Agar install.php database na bana sake

phpMyAdmin me:
1. New database banao: `monis_hot` (utf8mb4_unicode_ci).
2. `database.sql` import karo.
3. Phir `install.php` kholo taake admin account ban jaye.

---

## Admin panel

`login.html` par admin username + password daalo — seedha `admin.html` khulega.

Admin panel me:
- **Products** → Add Product / Edit / Delete / image upload
- **Categories** → Add Category / Edit / Delete / image upload
- **Orders** → status change, view, delete, CSV
- **Customers** → users list / delete
- **Messages** → contact messages
- **Settings** → admin username/password change, backup, reset menu

---

## Folder structure

```
monis-hot/
├── index.html, about.html, ...        # UI pages (design unchanged)
├── style.css, order-success.css
├── script.js, nav.js, admin.js, checkout.js, order-status.js, order-success.js
├── store.js                           # JS -> PHP API
├── api.php                            # PHP API (all actions)
├── api/
│   ├── config.php                     # database settings
│   ├── db.php                         # PDO connection
│   ├── helpers.php                    # validation + mapping helpers
│   └── seed.php                       # default products/categories/admin
├── database.sql                       # MySQL schema + demo data
├── install.php                        # one-time installer
├── images/                            # original product pictures
└── uploads/                           # admin-uploaded pictures
```

---

## Notes

- Uploaded images `uploads/` me random naam se save hoti hain.
- Admin image library me `images/` aur `uploads/` dono ki pictures dikhti hain.
- Order ka total hamesha database ki price se calculate hota hai (browser se price badal kar fraud nahi ho sakta).
- Login PHP session par chalta hai; session expire hone par admin panel khud login page par bhej deta hai.
- `api/config.php` me apne MySQL ke credentials likho. Is file ko public repo me password ke sath share mat karo.
