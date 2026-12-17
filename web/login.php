<?php

require_once __DIR__ . '/../lib/bootstrap.php';

gpdata_refresh_session();

session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="style.css">
    <title>Sign-in</title>
    <link rel="shortcut icon" href="icon.png" type="image/x-icon">
<body>
    <div class="container">
        <div class="form-box">
            <h1>Sign-Up</h1>
            <form id="authForm">
                
                <div class = "input-field" id="nameField">
                    <input type="email" placeholder="Email" id="Email" required>                 
                </div>
                <div class = "input-field">
                    <input type="password" placeholder="Password" id="Password" required>
                </div>
                <div class = "request-field">
                    <button type="submit" id="requestBtn">Sign Up</button>
                </div>
                <div class = "logout-field">
                    <button type="button" id="logoutBtn">Sign Out</button>
                </div>
                <button type="hidden" style="display: none;" id="token" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>"></button>
            </form>
            <div class="bottom-container" style="position:relative;bottom:0;width:100%;display:flex;justify-content:center;gap:10px;align-items:center;">
                <h5>Note: You must be signed in to create an account.</h5>
                <a href="database.php" style="font-size: 14px;">Database</a>
            </div>
        </div>
    </div>
<script>
let verified = false;
function verify() {
    fetch("verify.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        }
    })
    .then(response => response.text())
    .then(result => {
        verified = (result === '300');
        if (!verified) {
            window.location.href = document.referrer;
        }
    })
    .catch(error => {
        alert("Error verifying account!");
        verified = false;
    });
}
verify();
window.addEventListener("pageshow", function (event) {
    if (event.persisted) {
        verify();
    }
});
let nameField = document.getElementById("nameField");
let requestBtn = document.getElementById("requestBtn");
let logoutBtn = document.getElementById("logoutBtn");

// CHECK THE FORM VARIABLE THING WHEN SUBMITTED BASICALLY THE SAME FUNCTION AS AN OLDER VERSION 
// EXCEPT IT HAS CHECKS SO YOU DONT INPUT AN INVALID EMAIL
document.querySelector("form").addEventListener("submit", function(e) {
    e.preventDefault();
    const email = document.getElementById("Email").value.trim();
    const password = document.getElementById("Password").value.trim();
    const token = document.getElementById("token").value.trim();

    if (!email || !password) {
        alert("Email and password are required.");
        return;
    }
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(email)) {
        alert("Please enter a valid email address.");
        return;
    }
    if (verified) {
        fetch("sign-up.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: `email=${encodeURIComponent(email)}&password=${encodeURIComponent(password)}&csrf_token=${encodeURIComponent(token)}`
        })
        .then(response => response.text())
        .then(data => {
            if (data === '300') {
                alert("Account with email: " + email + " already exists!");
            } else if (data === '400') {
                alert("Invalid CSRF Token!");
            } else if (data === '600') {
                alert("Email: " + email + " is not a verified email!");
            } else if (data === '200') {
                alert("Successfully created account: " + email);
                window.location.href = "login.php";
            } else if (data === '500') {
                alert("Encountered unknown error creating account!");
            }
        })
        .catch(error => {
            console.error("Fetch error:", error);
            alert("Error adding user: " + error);
        });
    } else {
        window.location.href = document.referrer;
    }
})
logoutBtn.onclick = function(){
    fetch("logout.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
    })
    .then(response => response.text())
    .then(data => {
        if (data === "200") {
            alert("Signed Out.");
            window.location.href = "login.php";
        } else {
            alert("You are not signed in.");
        }
    });
}
</script>
</body>
</html>

