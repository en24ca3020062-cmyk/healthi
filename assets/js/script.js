// ============================================
// HEALTH.i - FRONTEND INTERACTIONS
// ============================================

document.addEventListener("DOMContentLoaded", function () {

    // ----------------------------------------
    // 1. MOBILE NAVIGATION
    // ----------------------------------------

    const menuToggle = document.getElementById("menuToggle");
    const navLinks = document.querySelector(".nav-links");
    const navButtons = document.querySelector(".nav-buttons");

    if (menuToggle) {

        menuToggle.addEventListener("click", function () {

            navLinks.classList.toggle("mobile-active");
            navButtons.classList.toggle("mobile-active");

            const icon = menuToggle.querySelector("i");

            if (navLinks.classList.contains("mobile-active")) {
                icon.classList.remove("fa-bars");
                icon.classList.add("fa-xmark");
            } else {
                icon.classList.remove("fa-xmark");
                icon.classList.add("fa-bars");
            }

        });

    }


    // ----------------------------------------
    // 2. CLOSE MOBILE MENU AFTER CLICKING LINK
    // ----------------------------------------

    document.querySelectorAll(".nav-links a").forEach(function (link) {

        link.addEventListener("click", function () {

            navLinks.classList.remove("mobile-active");
            navButtons.classList.remove("mobile-active");

            const icon = menuToggle.querySelector("i");

            if (icon) {
                icon.classList.remove("fa-xmark");
                icon.classList.add("fa-bars");
            }

        });

    });


    // ----------------------------------------
    // 3. ACTIVE NAVIGATION
    // ----------------------------------------

    const navigationLinks = document.querySelectorAll(".nav-links a");

    navigationLinks.forEach(function (link) {

        link.addEventListener("click", function () {

            navigationLinks.forEach(function (item) {
                item.classList.remove("active");
            });

            this.classList.add("active");

        });

    });


    // ----------------------------------------
    // 4. SCROLL TO TOP BUTTON
    // ----------------------------------------

    const scrollTopButton = document.createElement("button");

    scrollTopButton.innerHTML = '<i class="fa-solid fa-arrow-up"></i>';

    scrollTopButton.classList.add("scroll-top");

    scrollTopButton.setAttribute("aria-label", "Scroll to top");

    document.body.appendChild(scrollTopButton);


    window.addEventListener("scroll", function () {

        if (window.scrollY > 400) {
            scrollTopButton.classList.add("visible");
        } else {
            scrollTopButton.classList.remove("visible");
        }

    });


    scrollTopButton.addEventListener("click", function () {

        window.scrollTo({
            top: 0,
            behavior: "smooth"
        });

    });


    // ----------------------------------------
    // 5. PAGE LOADED
    // ----------------------------------------

    console.log("Health.i initialized successfully.");

});

// ==========================================
// DOCTOR SEARCH AND FILTER
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    const searchInput = document.getElementById("doctorSearch");
    const specializationFilter = document.getElementById("specializationFilter");

    const doctorCards = document.querySelectorAll(".doctor-card");

    const doctorCount = document.getElementById("doctorCount");
    const noResults = document.getElementById("noResults");
    const doctorGrid = document.getElementById("doctorGrid");

    if (!searchInput || !specializationFilter) {
        return;
    }

    function filterDoctors() {

        const searchText = searchInput.value.toLowerCase().trim();

        const selectedSpecialization = specializationFilter.value;

        let visibleDoctors = 0;

        doctorCards.forEach(function (card) {

            const doctorName = card.dataset.name.toLowerCase();

            const doctorSpecialization = card.dataset.specialization;

            const matchesSearch =
                doctorName.includes(searchText) ||
                doctorSpecialization.toLowerCase().includes(searchText);

            const matchesSpecialization =
                selectedSpecialization === "all" ||
                doctorSpecialization === selectedSpecialization;

            if (matchesSearch && matchesSpecialization) {

                card.style.display = "";

                visibleDoctors++;

            } else {

                card.style.display = "none";

            }

        });


        // Update count

        doctorCount.textContent = visibleDoctors + " Doctors Available";


        // Empty state

        if (visibleDoctors === 0) {

            doctorGrid.style.display = "none";

            noResults.style.display = "block";

        } else {

            doctorGrid.style.display = "grid";

            noResults.style.display = "none";

        }

    }


    searchInput.addEventListener("input", filterDoctors);

    specializationFilter.addEventListener("change", filterDoctors);

});