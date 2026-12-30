document.querySelectorAll(".password-eye").forEach((button) => {
    button.addEventListener("click", () => {
        const input = button.parentElement.querySelector("input");
        const show = input.type === "password";
        input.type = show ? "text" : "password";
        button.setAttribute("aria-label", show ? "Hide password" : "Show password");
        button.firstElementChild.className = show ? "fa-regular fa-eye-slash" : "fa-regular fa-eye";
    });
});
