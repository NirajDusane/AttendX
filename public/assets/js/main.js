// Wait for the DOM to load completely
document.addEventListener("DOMContentLoaded", () => {
    const themeToggleBtn = document.getElementById("theme-toggle");
    const htmlElement = document.documentElement; // <html> tag

    // 1. Check if user already selected a theme previously (LocalStorage)
    const savedTheme = localStorage.getItem("theme");

    if (savedTheme) {
        htmlElement.setAttribute("data-theme", savedTheme);
    } else {
        // Default to light theme if no preference
        htmlElement.setAttribute("data-theme", "light");
    }

    // 2. Toggle Theme on Button Click
    themeToggleBtn.addEventListener("click", () => {
        const currentTheme = htmlElement.getAttribute("data-theme");
        let newTheme = "light";

        if (currentTheme === "light") {
            newTheme = "dark";
        }

        // Apply new theme and save to LocalStorage
        htmlElement.setAttribute("data-theme", newTheme);
        localStorage.setItem("theme", newTheme);
    });
    const sidebarToggleBtn = document.getElementById("sidebar-toggle");
    const sidebar = document.getElementById("sidebar");
    const mainWrapper = document.getElementById("main-wrapper");

    if (sidebarToggleBtn && sidebar && mainWrapper) {
        sidebarToggleBtn.onclick = null;

        sidebarToggleBtn.addEventListener("click", (e) => {
            e.preventDefault();
            e.stopImmediatePropagation(); 

            console.log("Sidebar Toggle Clicked!");

            sidebar.classList.toggle("collapsed");
            mainWrapper.classList.toggle("expanded");
        });
    } else {
        console.error("Sidebar elements not found in the DOM!");
    }
});
// This function can be called from ANY page!
function showToast(type, message) {
    // 1. Check if container exists, if not, create it automatically
    let container = document.getElementById("toast-container");
    if (!container) {
        container = document.createElement("div");
        container.id = "toast-container";
        document.body.appendChild(container);
    }

    // 2. Select the right SVG Icon based on type (success, error, warning, info)
    let iconSvg = "";
    if (type === "success") {
        iconSvg = `<svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>`;
    } else if (type === "error") {
        iconSvg = `<svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m12 13.625-5.58 5.58m0-11.16L12 13.625m0 0 5.58-5.58m-5.58 5.58 5.58 5.58" /><circle cx="12" cy="12" r="10" /></svg>`;
    } else if (type === "warning") {
        iconSvg = `<svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3Z" /></svg>`;
    } else {
        iconSvg = `<svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>`;
    }

    // 3. Create the Toast Element
    const toast = document.createElement("div");
    toast.className = `custom-toast toast-${type}`;

    toast.innerHTML = `
        ${iconSvg}
        <span class="toast-message" style="flex-1"></span>
        <button class="toast-close" onclick="this.parentElement.remove()">
            <svg style="width:18px;height:18px" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
        </button>
    `;

    // Message is inserted as plain text so uploaded/user-supplied text can never run as HTML
    toast.querySelector(".toast-message").textContent = message;

    // 4. Add to screen
    container.appendChild(toast);

    // 5. Trigger slide-in animation
    setTimeout(() => {
        toast.classList.add("show");
    }, 10);

    // 6. Auto-remove after 4 seconds
    setTimeout(() => {
        toast.classList.remove("show"); // Slide out
        setTimeout(() => toast.remove(), 400); // Remove from HTML
    }, 4000);
}
