document.addEventListener("DOMContentLoaded", () => {
    const navbar = document.querySelector(".navbar");
    const links = navbar?.querySelector(".nav-links");

    if (!navbar || !links) {
        return;
    }

    if (!links.id) {
        links.id = "primary-navigation";
    }

    const toggle = document.createElement("button");
    toggle.type = "button";
    toggle.className = "nav-toggle";
    toggle.setAttribute("aria-controls", links.id);
    toggle.setAttribute("aria-expanded", "false");
    toggle.setAttribute("aria-label", "Open navigation menu");
    toggle.textContent = "Menu";

    const setMenuOpen = (isOpen) => {
        toggle.setAttribute("aria-expanded", String(isOpen));
        toggle.setAttribute(
            "aria-label",
            isOpen ? "Close navigation menu" : "Open navigation menu"
        );
        toggle.textContent = isOpen ? "Close" : "Menu";
        links.classList.toggle("is-open", isOpen);
    };

    toggle.addEventListener("click", () => {
        setMenuOpen(toggle.getAttribute("aria-expanded") !== "true");
    });

    links.addEventListener("click", (event) => {
        if (event.target instanceof Element && event.target.closest("a, button")) {
            setMenuOpen(false);
        }
    });

    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape" && toggle.getAttribute("aria-expanded") === "true") {
            setMenuOpen(false);
            toggle.focus();
        }
    });

    window.addEventListener("resize", () => {
        if (window.innerWidth > 768) {
            setMenuOpen(false);
        }
    });

    navbar.insertBefore(toggle, links);
});
