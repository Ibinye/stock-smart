
// GET THE PASSWORD INPUT
const passwordInput = document.getElementById("password");

// GET THE PASSWORD TOGGLE BUTTON
const togglePassword = document.getElementById("togglePassword");

// SHOW OR HIDE PASSWORD
togglePassword.addEventListener("click", function () {

    if (passwordInput.type === "password") {

        passwordInput.type = "text";

        togglePassword.innerHTML = '<i class="fa-solid fa-eye"></i>';

        togglePassword.setAttribute("aria-label", "Hide password");

    } else {

        passwordInput.type = "password";

        togglePassword.innerHTML = '<i class="fa-solid fa-eye-slash"></i>';

        togglePassword.setAttribute("aria-label", "Show password");

    }

});
