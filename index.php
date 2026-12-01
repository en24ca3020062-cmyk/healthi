<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Health.i | Healthcare, Simplified</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

</head>

<body>

    <!-- NAVBAR -->

    <header class="navbar">

        <div class="container navbar-container">

            <a href="index.php" class="logo">
                Health<span>.i</span>
            </a>

            <nav class="nav-links">
                <a href="index.php" class="active">Home</a>
                <a href="#services">Services</a>
                <a href="patient/doctors.php">Doctors</a>
                <a href="#hospitals">Hospitals</a>
            </nav>

            <div class="nav-buttons">

                <a href="login.php" class="login-link">Login</a>

                <a href="register.php" class="btn btn-primary nav-register">
                    Get Started
                </a>

            </div>

            <button class="menu-toggle" id="menuToggle">
                <i class="fa-solid fa-bars"></i>
            </button>

        </div>

    </header>


    <!-- HERO SECTION -->

    <section class="hero">

        <div class="container hero-container">

            <div class="hero-content">

                <div class="hero-badge">
                    <i class="fa-solid fa-heart-pulse"></i>
                    Healthcare, Simplified
                </div>

                <h1>
                    Your Health.<br>
                    Our <span>Priority.</span>
                </h1>

                <p class="hero-description">
                    Connecting patients, doctors, hospitals, and pharmacies
                    through one seamless healthcare platform.
                    Healthcare management made simple, accessible, and smarter.
                </p>

                <div class="hero-buttons">

                    <a href="register.php" class="btn btn-primary">
                        Get Started
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                    <a href="#services" class="btn btn-outline">
                        Explore Services
                    </a>

                </div>

                <div class="hero-trust">

                    <div class="trust-item">
                        <i class="fa-solid fa-shield-heart"></i>
                        <span>Secure Platform</span>
                    </div>

                    <div class="trust-item">
                        <i class="fa-solid fa-user-doctor"></i>
                        <span>Doctor Access</span>
                    </div>

                </div>

            </div>


            <!-- HERO VISUAL -->

            <div class="hero-visual">

                <div class="hero-image-wrapper">

                    <div class="hero-image-background"></div>

                    <div class="medical-icon icon-one">
                        <i class="fa-solid fa-heart-pulse"></i>
                    </div>

                    <div class="medical-icon icon-two">
                        <i class="fa-solid fa-stethoscope"></i>
                    </div>

                    <div class="medical-icon icon-three">
                        <i class="fa-solid fa-shield-heart"></i>
                    </div>

                    <div class="medical-card">

                        <div class="medical-card-icon">
                            <i class="fa-solid fa-calendar-check"></i>
                        </div>

                        <div>
                            <h4>Healthcare Made Easy</h4>
                            <p>Your care, connected.</p>
                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- SERVICES -->

    <section class="services section-padding" id="services">

        <div class="container">

            <div class="section-heading">

                <span class="section-label">OUR SERVICES</span>

                <h2>Healthcare at your <span>fingertips.</span></h2>

                <p>
                    Everything you need to manage your healthcare,
                    all in one place.
                </p>

            </div>


            <div class="services-grid">

                <div class="service-card">

                    <div class="service-icon blue">
                        <i class="fa-solid fa-user-doctor"></i>
                    </div>

                    <h3>Find Doctors</h3>

                    <p>
                        Find doctors based on specialization,
                        qualifications, and availability.
                    </p>

                    <a href="patient/doctors.php">
                        Explore Doctors
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                </div>


                <div class="service-card">

                    <div class="service-icon green">
                        <i class="fa-solid fa-calendar-check"></i>
                    </div>

                    <h3>Appointments</h3>

                    <p>
                        Book appointments and manage your
                        healthcare schedule.
                    </p>

                    <a href="login.php">
                        Book Appointment
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                </div>


                <div class="service-card">

                    <div class="service-icon purple">
                        <i class="fa-solid fa-file-medical"></i>
                    </div>

                    <h3>Digital Prescriptions</h3>

                    <p>
                        Access and manage your digital
                        prescriptions conveniently.
                    </p>

                    <a href="login.php">
                        View Prescriptions
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                </div>


                <div class="service-card">

                    <div class="service-icon orange">
                        <i class="fa-solid fa-capsules"></i>
                    </div>

                    <h3>Medicines</h3>

                    <p>
                        Browse medicines and manage
                        medicine orders.
                    </p>

                    <a href="login.php">
                        Explore Medicines
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                </div>

            </div>

        </div>

    </section>


    <!-- WHY HEALTH.I -->

    <section class="why-section section-padding" id="doctors">

        <div class="container why-container">

            <div class="why-content">

                <span class="section-label">WHY HEALTH.i</span>

                <h2>Healthcare that works <span>around you.</span></h2>

                <p>
                    Health.i brings together healthcare services
                    in one platform, helping patients and
                    healthcare providers stay connected.
                </p>

                <div class="feature-list">

                    <div class="feature-item">
                        <div class="feature-icon">
                            <i class="fa-solid fa-user-doctor"></i>
                        </div>

                        <div>
                            <h3>Connected Healthcare</h3>
                            <p>Patients and doctors connected through one platform.</p>
                        </div>
                    </div>


                    <div class="feature-item">
                        <div class="feature-icon">
                            <i class="fa-solid fa-calendar-days"></i>
                        </div>

                        <div>
                            <h3>Simple Appointment Management</h3>
                            <p>Organize and manage appointments conveniently.</p>
                        </div>
                    </div>


                    <div class="feature-item">
                        <div class="feature-icon">
                            <i class="fa-solid fa-hospital"></i>
                        </div>

                        <div>
                            <h3>Healthcare Network</h3>
                            <p>Hospitals, doctors, and medical shops in one ecosystem.</p>
                        </div>
                    </div>

                </div>

            </div>


            <div class="why-visual">

                <div class="why-main-card">

                    <div class="why-card-top">
                        <i class="fa-solid fa-heart-pulse"></i>
                        <span>Health.i</span>
                    </div>

                    <div class="pulse-circle">
                        <i class="fa-solid fa-heart"></i>
                    </div>

                    <h3>Care Connected.</h3>

                    <p>
                        A better way to access and manage healthcare.
                    </p>

                </div>

            </div>

        </div>

    </section>


    <!-- HOSPITAL SECTION -->

    <section class="hospital-section section-padding" id="hospitals">

        <div class="container hospital-container">

            <div class="hospital-content">

                <span class="section-label">FOR HEALTHCARE PROVIDERS</span>

                <h2>Better management.<br>
                    <span>Better connections.</span>
                </h2>

                <p>
                    Empower hospitals, doctors, and medical shops
                    with a unified platform to manage their
                    services and connect with patients.
                </p>

                <a href="register.php" class="btn btn-primary">
                    Join Health.i
                    <i class="fa-solid fa-arrow-right"></i>
                </a>

            </div>

            <div class="provider-grid">

                <div class="provider-card">
                    <i class="fa-solid fa-hospital"></i>
                    <h3>Hospitals</h3>
                    <p>Manage facilities and healthcare services.</p>
                </div>

                <div class="provider-card">
                    <i class="fa-solid fa-user-doctor"></i>
                    <h3>Doctors</h3>
                    <p>Manage appointments and patient consultations.</p>
                </div>

                <div class="provider-card">
                    <i class="fa-solid fa-prescription-bottle-medical"></i>
                    <h3>Medical Shops</h3>
                    <p>Manage medicines, inventory, and orders.</p>
                </div>

                <div class="provider-card">
                    <i class="fa-solid fa-users-gear"></i>
                    <h3>Administration</h3>
                    <p>Manage the healthcare platform.</p>
                </div>

            </div>

        </div>

    </section>


    <!-- CALL TO ACTION -->

    <section class="cta-section">

        <div class="container cta-container">

            <div>
                <h2>Your healthcare journey starts here.</h2>

                <p>
                    Explore a simpler way to connect with healthcare.
                </p>
            </div>

            <a href="register.php" class="btn btn-white">
                Create Your Account
                <i class="fa-solid fa-arrow-right"></i>
            </a>

        </div>

    </section>


    <!-- FOOTER -->

    <footer class="footer">

        <div class="container footer-container">

            <div class="footer-brand">

                <a href="index.php" class="logo">
                    Health<span>.i</span>
                </a>

                <p>
                    Connecting healthcare through technology.
                    Making healthcare management simpler
                    and more accessible.
                </p>

            </div>


            <div class="footer-links">

                <h4>Platform</h4>

                <a href="#services">Services</a>
                <a href="#doctors">Doctors</a>
                <a href="#hospitals">Hospitals</a>

            </div>


            <div class="footer-links">

                <h4>Account</h4>

                <a href="login.php">Login</a>
                <a href="register.php">Register</a>

            </div>


            <div class="footer-links">

                <h4>Project</h4>

                <span>Health.i</span>
                <span>Hospital Management System</span>
                <span>Academic Project</span>

            </div>

        </div>


        <div class="footer-bottom">

            <p>© 2026 Health.i. All rights reserved.</p>

            <p>Built with technology for better healthcare.</p>

        </div>

    </footer>


    <script src="assets/js/script.js"></script>

</body>

</html>