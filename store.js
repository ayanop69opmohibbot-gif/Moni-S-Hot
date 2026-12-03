// ============================================================
//  Data layer for Moni's Hot
//  Every page talks to Store, and Store talks to the PHP API
//  (api.php) which reads/writes the MySQL database.
// ============================================================
(function (root) {
    "use strict";

    var API = "api.php";
    var Store = { mode: "server" };

    var currentUser = null;
    var adminLogged = false;

    /* ---------------------------------------------------------- helpers */

    function ssGet(key) { try { return root.sessionStorage.getItem(key); } catch (e) { return null; } }
    function ssSet(key, value) { try { root.sessionStorage.setItem(key, value); } catch (e) { } }
    function ssDel(key) { try { root.sessionStorage.removeItem(key); } catch (e) { } }

    function makeError(message) {
        var err = new Error(message);
        err.userMessage = message;
        return err;
    }

    function notifyAuth() {
        if (typeof Store.onAuthChanged === "function") {
            try { Store.onAuthChanged(); } catch (e) { }
        }
    }

    function api(action, options) {
        options = options || {};
        var init = {
            method: options.method || "GET",
            credentials: "same-origin",
            cache: "no-store",
            headers: {}
        };
        if (options.body !== undefined) {
            init.headers["Content-Type"] = "application/json";
            init.body = JSON.stringify(options.body);
        }

        return fetch(API + "?action=" + encodeURIComponent(action), init).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) {
                    var err = new Error(data.error || "Request failed");
                    err.userMessage = data.error || "Request failed";
                    err.status = response.status;

                    if (response.status === 401) {
                        if (options.admin) {
                            adminLogged = false;
                            ssDel("adminLoggedIn");
                            if (typeof Store.onAuthLost === "function") Store.onAuthLost();
                        } else if (options.user) {
                            currentUser = null;
                            ssDel("islogin");
                            ssDel("userName");
                            notifyAuth();
                        }
                    }
                    throw err;
                }
                return data;
            });
        });
    }

    /* ---------------------------------------------------------- startup */

    // Checks the API, restores the PHP session (if the browser still has it)
    // and keeps the login buttons in sync.
    Store.ready = (function () {
        return api("ping").then(function (j) {
            if (!j || !j.ok) throw new Error("Backend not available");
            return api("user-me");
        }).then(function (me) {
            currentUser = me && me.loggedIn ? { name: me.name || "", email: me.email || "" } : null;
            adminLogged = !!(me && me.admin);

            if (currentUser) {
                ssSet("islogin", "email");
                ssSet("userName", currentUser.name);
            } else {
                ssDel("islogin");
                ssDel("userName");
            }
            if (adminLogged) ssSet("adminLoggedIn", "true");
            else ssDel("adminLoggedIn");

            notifyAuth();
        }).catch(function () {
            // If the API or database is down, page scripts show a load error.
        });
    })();

    /* ---------------------------------------------------------- visitor login */

    Store.isLoggedIn = function () { return !!currentUser; };

    Store.requireLogin = function () {
        try {
            root.sessionStorage.setItem("afterLogin", location.pathname.split("/").pop() + location.search);
        } catch (e) { }
        location.assign("login.html");
    };

    Store.afterLoginTarget = function () {
        var target = null;
        try {
            target = root.sessionStorage.getItem("afterLogin");
            root.sessionStorage.removeItem("afterLogin");
        } catch (e) { }
        return target && /^[\w%. -]+\.html(\?[^#\s]*)?$/.test(target) ? target : "index.html";
    };

    Store.loginUser = function (email, password) {
        return api("user-login", {
            method: "POST",
            user: true,
            body: { email: email, password: password }
        }).then(function (user) {
            currentUser = { name: user.name || "", email: user.email || email };
            ssSet("islogin", "email");
            ssSet("userName", currentUser.name);
            notifyAuth();
            return { name: currentUser.name, email: currentUser.email };
        });
    };

    Store.registerUser = function (user) {
        return api("user-register", { method: "POST", body: user });
    };

    Store.logout = function () {
        return api("logout", { method: "POST", body: {} }).catch(function () { }).then(function () {
            currentUser = null;
            adminLogged = false;
            ssDel("islogin");
            ssDel("userName");
            ssDel("userToken");
            ssDel("adminLoggedIn");
            notifyAuth();
            return { ok: true };
        });
    };

    /* ---------------------------------------------------------- admin login */

    Store.adminLogin = function (username, password) {
        return api("admin-login", {
            method: "POST",
            body: { username: username, password: password }
        }).then(function () {
            adminLogged = true;
            ssSet("adminLoggedIn", "true");
            notifyAuth();
            return true;
        });
    };

    // Used by admin.js. No onAuthLost alert here (the panel redirects by itself).
    Store.adminCheck = function () {
        return api("admin-check").then(function () {
            adminLogged = true;
            return true;
        }, function () {
            adminLogged = false;
            ssDel("adminLoggedIn");
            return false;
        });
    };

    /* ---------------------------------------------------------- images */

    Store.imgSrc = function (name) {
        name = String(name == null ? "" : name);
        if (/^(https?:)?\/\//i.test(name)) return name;
        if (/^data:image\//i.test(name)) return name;
        if (/^uploads\//.test(name) || /^images\//.test(name)) return name;
        return "images/" + name;
    };

    function readFileAsDataUrl(file) {
        return new Promise(function (resolve, reject) {
            var reader = new FileReader();
            reader.onload = function () { resolve(reader.result); };
            reader.onerror = function () { reject(makeError("Could not read the file")); };
            reader.readAsDataURL(file);
        });
    }

    Store.uploadImage = function (file) {
        if (!/^image\/(jpeg|png|webp|gif)$/.test(file.type)) {
            return Promise.reject(makeError("Only JPG, PNG, WEBP or GIF pictures are allowed"));
        }
        if (file.size > 8 * 1024 * 1024) {
            return Promise.reject(makeError("Picture must be smaller than 8 MB"));
        }
        return readFileAsDataUrl(file).then(function (dataUrl) {
            return api("admin-upload", { method: "POST", admin: true, body: { data: dataUrl } });
        });
    };

    /* ---------------------------------------------------------- public shop */

    Store.getProducts = function () { return api("products"); };
    Store.getCategories = function () { return api("categories"); };

    Store.addOrder = function (order) {
        return api("order-create", { method: "POST", user: true, body: order });
    };

    Store.cancelOrder = function (orderId) {
        return api("order-cancel", { method: "POST", body: { orderId: orderId } });
    };

    Store.addMessage = function (message) {
        return api("message-create", { method: "POST", body: message });
    };

    /* ---------------------------------------------------------- admin products */

    Store.adminProducts = function () {
        return api("admin-products", { admin: true });
    };

    Store.saveProduct = function (product) {
        return api("admin-product-save", { method: "POST", admin: true, body: product });
    };

    Store.deleteProduct = function (id) {
        return api("admin-product-delete", { method: "POST", admin: true, body: { id: id } });
    };

    /* ---------------------------------------------------------- admin categories */

    Store.saveCategory = function (category) {
        return api("admin-category-save", { method: "POST", admin: true, body: category });
    };

    Store.deleteCategory = function (name) {
        return api("admin-category-delete", { method: "POST", admin: true, body: { name: name } });
    };

    /* ---------------------------------------------------------- admin orders */

    Store.adminOrders = function () {
        return api("admin-orders", { admin: true });
    };

    Store.setOrderStatus = function (orderId, status) {
        return api("admin-order-status", { method: "POST", admin: true, body: { orderId: orderId, status: status } });
    };

    Store.deleteOrder = function (orderId) {
        return api("admin-order-delete", { method: "POST", admin: true, body: { orderId: orderId } });
    };

    Store.clearOrders = function () {
        return api("admin-orders-clear", { method: "POST", admin: true, body: {} });
    };

    /* ---------------------------------------------------------- admin messages */

    Store.adminMessages = function () {
        return api("admin-messages", { admin: true });
    };

    Store.markMessage = function (id, read) {
        return api("admin-message-read", { method: "POST", admin: true, body: { id: id, read: read } });
    };

    Store.deleteMessage = function (id) {
        return api("admin-message-delete", { method: "POST", admin: true, body: { id: id } });
    };

    Store.clearMessages = function () {
        return api("admin-messages-clear", { method: "POST", admin: true, body: {} });
    };

    /* ---------------------------------------------------------- admin users */

    Store.adminUsers = function () {
        return api("admin-users", { admin: true });
    };

    Store.deleteUser = function (id) {
        return api("admin-user-delete", { method: "POST", admin: true, body: { id: id } });
    };

    /* ---------------------------------------------------------- admin images */

    Store.adminImages = function () {
        return api("admin-images", { admin: true });
    };

    /* ---------------------------------------------------------- settings / backup */

    Store.saveAdminSettings = function (settings) {
        return api("admin-settings", { method: "POST", admin: true, body: settings });
    };

    Store.resetProducts = function () {
        return api("admin-reset-products", { method: "POST", admin: true, body: {} });
    };

    Store.exportAll = function () {
        return api("admin-export", { admin: true });
    };

    root.Store = Store;
})(window);
