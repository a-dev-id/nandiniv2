//
import Alpine from "alpinejs";
import { filterVouchers } from "./voucher-filters";

window.Alpine = Alpine;

const SLICK_STYLES = [
    "https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick.css",
    "https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick-theme.css",
];

const JQUERY_SCRIPT = "https://code.jquery.com/jquery-3.7.1.min.js";
const SLICK_SCRIPT = "https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick.min.js";

let jqueryPromise = null;
let slickPromise = null;
let carouselObserver = null;
let carouselInitializationQueue = Promise.resolve();
let youtubeApiPromise = null;
let activeAutoloadYouTubeEmbed = null;

const CAROUSEL_SELECTOR = ".itemcarousel-slick, .guest-review-slider";
const CAROUSEL_PRELOAD_MARGIN = "300px 0px";

function loadStyle(href) {
    if (document.querySelector(`link[href="${href}"]`)) {
        return;
    }

    const link = document.createElement("link");
    link.rel = "stylesheet";
    link.href = href;
    document.head.appendChild(link);
}

function loadScript(src) {
    const existing = document.querySelector(`script[src="${src}"]`);

    if (existing?.dataset.loaded === "true") {
        return Promise.resolve();
    }

    if (existing) {
        return new Promise((resolve, reject) => {
            existing.addEventListener("load", resolve, { once: true });
            existing.addEventListener("error", reject, { once: true });
        });
    }

    return new Promise((resolve, reject) => {
        const script = document.createElement("script");
        script.src = src;
        script.async = true;
        script.onload = () => {
            script.dataset.loaded = "true";
            resolve();
        };
        script.onerror = reject;
        document.head.appendChild(script);
    });
}

function ensureJquery() {
    if (window.jQuery) {
        return Promise.resolve(window.jQuery);
    }

    jqueryPromise ??= loadScript(JQUERY_SCRIPT).then(() => window.jQuery);

    return jqueryPromise;
}

function ensureSlick() {
    if (window.jQuery?.fn?.slick) {
        return Promise.resolve(window.jQuery);
    }

    SLICK_STYLES.forEach(loadStyle);

    slickPromise ??= ensureJquery()
        .then(() => loadScript(SLICK_SCRIPT))
        .then(() => window.jQuery)
        .then(($) => {
            document.dispatchEvent(new CustomEvent("nandini:slick-ready"));
            return $;
        });

    return slickPromise;
}

window.Nandini = {
    ...(window.Nandini || {}),
    ensureSlick,
};

function onPageReady(callback) {
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", callback, { once: true });
    } else {
        callback();
    }

    document.addEventListener("livewire:navigated", callback);
}

function toggleClasses(element, addClasses = [], removeClasses = []) {
    if (!element) {
        return;
    }

    element.classList.remove(...removeClasses);
    element.classList.add(...addClasses);
}

function initNavbarScroll() {
    const navbar = document.getElementById("mainNavbar");
    const logo = document.getElementById("navLogo");
    const inner = document.getElementById("navInner");
    const bookBtn = document.getElementById("navBookBtn");
    const navLeft = document.getElementById("navLeft");
    const navIcons = document.getElementById("navIcons");

    if (!navbar || !logo || !inner) {
        return;
    }

    function handleScroll() {
        const scrolled = navbar.dataset.navbarMode === "solid" || window.scrollY > 30;

        if (scrolled) {
            toggleClasses(navbar, ["bg-white", "text-slate-700", "shadow"], ["bg-black/35", "backdrop-blur-md", "text-white"]);
            toggleClasses(inner, ["lg:h-20"], ["lg:h-28"]);
            toggleClasses(logo, ["lg:h-16"], ["lg:h-24", "brightness-0", "invert"]);
            toggleClasses(navLeft, ["text-slate-700"], ["text-white"]);
            toggleClasses(navIcons, ["text-slate-700"]);
            toggleClasses(bookBtn, ["bg-[#A88444]", "border-[#A88444]", "text-white"], ["bg-white", "border-white", "text-slate-700"]);
        } else {
            toggleClasses(navbar, ["bg-black/35", "text-white"], ["bg-white", "text-slate-700", "shadow", "backdrop-blur-md"]);
            toggleClasses(inner, ["lg:h-28"], ["lg:h-20"]);
            toggleClasses(logo, ["lg:h-24", "brightness-0", "invert"], ["lg:h-16"]);
            toggleClasses(navLeft, ["text-white"], ["text-slate-700"]);
            toggleClasses(navIcons, [], ["text-slate-700"]);
            toggleClasses(bookBtn, ["bg-white", "border-white", "text-slate-700"], ["bg-[#A88444]", "border-[#A88444]", "text-white"]);
        }
    }

    handleScroll();
    window.removeEventListener("scroll", handleScroll);
    window.addEventListener("scroll", handleScroll, { passive: true });
}

function initNavbarActions() {
    const bookButton = document.getElementById("navBookBtn");
    const bookMenu = document.getElementById("navBookMenu");

    if (bookButton?.dataset.nandiniBound !== "true") {
        bookButton?.addEventListener("click", (event) => {
            event.preventDefault();
            event.stopPropagation();
            bookMenu?.classList.toggle("hidden");
        });

        if (bookButton) {
            bookButton.dataset.nandiniBound = "true";
        }
    }

    if (document.documentElement.dataset.nandiniGlobalNavBound !== "true") {
        document.addEventListener("click", (event) => {
            if (!event.target.closest("#navBookBtn, #navBookMenu")) {
                document.getElementById("navBookMenu")?.classList.add("hidden");
            }
        });

        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape") {
                document.getElementById("navBookMenu")?.classList.add("hidden");
            }
        });

        document.documentElement.dataset.nandiniGlobalNavBound = "true";
    }
}

function updateSlickAccessibility($el) {
    $el.find(".slick-slide[aria-hidden='true'] a, .slick-slide[aria-hidden='true'] button, .slick-slide[aria-hidden='true'] input, .slick-slide[aria-hidden='true'] select, .slick-slide[aria-hidden='true'] textarea, .slick-slide[aria-hidden='true'] [tabindex]")
        .attr("tabindex", "-1")
        .attr("aria-hidden", "true");

    $el.find(".slick-slide[aria-hidden='false'] a, .slick-slide[aria-hidden='false'] button, .slick-slide[aria-hidden='false'] input, .slick-slide[aria-hidden='false'] select, .slick-slide[aria-hidden='false'] textarea")
        .removeAttr("tabindex")
        .removeAttr("aria-hidden");
}

function initializeItemCarousel($el) {
    if ($el.hasClass("slick-initialized")) {
        $el.slick("refresh");
        updateSlickAccessibility($el);
        return;
    }

    const $wrap = $el.closest(".item-carousel-wrap");
    const slidesToShow = Number($el.data("slides-to-show")) || 3;
    const showDots = String($el.data("show-dots")) !== "false";

    $el.off(".nandiniCarousel");
    $el.on("init.nandiniCarousel reInit.nandiniCarousel afterChange.nandiniCarousel setPosition.nandiniCarousel", function () {
        updateSlickAccessibility($el);
    });

    $el.slick({
        slidesToShow,
        slidesToScroll: 1,
        infinite: true,
        arrows: true,
        prevArrow: $wrap.find(".itemcarousel-prev"),
        nextArrow: $wrap.find(".itemcarousel-next"),
        dots: showDots,
        speed: 450,
        responsive: [
            { breakpoint: 1024, settings: { slidesToShow: 2 } },
            { breakpoint: 640, settings: { slidesToShow: 1 } },
        ],
    });
}

function initializeGuestReviewSlider($slider) {
    if ($slider.hasClass("slick-initialized")) {
        $slider.slick("refresh");
        return;
    }

    const total = Number($slider.data("total") || 0);

    $slider.slick({
        slidesToShow: 1,
        slidesToScroll: 1,
        adaptiveHeight: true,
        arrows: total > 1,
        dots: total > 1,
        appendDots: $slider.closest("section").find(".guest-review-dots"),
        infinite: total > 1,
        prevArrow: $slider.closest("section").find(".guest-review-prev"),
        nextArrow: $slider.closest("section").find(".guest-review-next"),
        speed: 450,
    });
}

function initializeCarousel(carousel) {
    if (!carousel.isConnected || carousel.dataset.nandiniCarouselInitialized === "true") {
        return Promise.resolve();
    }

    carousel.dataset.nandiniCarouselInitialized = "true";

    return ensureSlick()
        .then(($) => {
            if (!carousel.isConnected) {
                return;
            }

            const $carousel = $(carousel);

            if (carousel.matches(".itemcarousel-slick")) {
                initializeItemCarousel($carousel);
            } else {
                initializeGuestReviewSlider($carousel);
            }
        })
        .catch((error) => {
            delete carousel.dataset.nandiniCarouselInitialized;
            console.error("Unable to initialize carousel.", error);
        });
}

function queueCarouselInitialization(carousel) {
    carouselInitializationQueue = carouselInitializationQueue
        .then(() => initializeCarousel(carousel))
        .then(() => new Promise((resolve) => window.requestAnimationFrame(resolve)));
}

function initDeferredCarousels() {
    const carousels = document.querySelectorAll(`${CAROUSEL_SELECTOR}:not([data-nandini-carousel-observed])`);

    if (!carousels.length) {
        return;
    }

    if (!("IntersectionObserver" in window)) {
        carousels.forEach((carousel) => {
            carousel.dataset.nandiniCarouselObserved = "true";
            queueCarouselInitialization(carousel);
        });
        return;
    }

    carouselObserver ??= new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) {
                return;
            }

            carouselObserver.unobserve(entry.target);
            queueCarouselInitialization(entry.target);
        });
    }, {
        rootMargin: CAROUSEL_PRELOAD_MARGIN,
        threshold: 0,
    });

    carousels.forEach((carousel) => {
        carousel.dataset.nandiniCarouselObserved = "true";
        carouselObserver.observe(carousel);
    });
}

function preloadSlickForLegacyCarousels() {
    if (document.querySelector(".dashboard-reward-carousel, .dashboard-accommodation-carousel, .reward-carousel-items")) {
        ensureSlick();
    }
}

function initVoucherGallery() {
    const galleries = document.querySelectorAll(".voucher-gallery");

    if (!galleries.length) {
        return;
    }

    ensureSlick().then(($) => {
        $(".voucher-gallery").each(function () {
            const $gallery = $(this);
            const $wrap = $gallery.closest("[data-voucher-gallery-wrap]");
            const total = Number($gallery.data("total") || 0);

            if ($gallery.hasClass("slick-initialized")) {
                $gallery.slick("refresh");
                return;
            }

            $gallery.slick({
                slidesToShow: 1,
                slidesToScroll: 1,
                infinite: total > 1,
                arrows: total > 1,
                dots: total > 1,
                prevArrow: $wrap.find(".voucher-gallery-prev"),
                nextArrow: $wrap.find(".voucher-gallery-next"),
                speed: 450,
            });
        });
    });
}

function initDeferredYouTubeEmbeds() {
    const embeds = document.querySelectorAll("[data-youtube-embed]:not([data-loaded='true'])");

    if (!embeds.length) {
        return;
    }

    const ensureYouTubeApi = () => {
        if (window.YT?.Player) {
            return Promise.resolve(window.YT);
        }

        if (youtubeApiPromise) {
            return youtubeApiPromise;
        }

        youtubeApiPromise = new Promise((resolve, reject) => {
            const previousReadyHandler = window.onYouTubeIframeAPIReady;

            window.onYouTubeIframeAPIReady = () => {
                previousReadyHandler?.();
                resolve(window.YT);
            };

            let script = document.querySelector("script[src='https://www.youtube.com/iframe_api']");

            if (!script) {
                script = document.createElement("script");
                script.src = "https://www.youtube.com/iframe_api";
                script.async = true;
                document.head.appendChild(script);
            }

            script.addEventListener("error", () => {
                youtubeApiPromise = null;
                reject(new Error("Unable to load the YouTube player API."));
            }, { once: true });
        });

        return youtubeApiPromise;
    };

    const setPosterVisible = (embed, visible) => {
        const poster = embed.querySelector("[data-youtube-poster]");

        if (!poster) {
            return;
        }

        poster.classList.toggle("opacity-0", !visible);
        poster.classList.toggle("pointer-events-none", !visible);
    };

    const handlePlayerFailure = (embed, player = null) => {
        setPosterVisible(embed, true);
        embed.dataset.youtubeState = "error";

        if (player?.destroy) {
            player.destroy();
        } else {
            embed.querySelector("iframe")?.remove();
        }

        if (activeAutoloadYouTubeEmbed === embed) {
            activeAutoloadYouTubeEmbed = null;
        }
    };

    const loadEmbed = (embed) => {
        if (embed.dataset.loaded === "true" || embed.dataset.youtubeState === "error" || !embed.dataset.src) {
            return;
        }

        if (embed.dataset.autoload === "true") {
            if (activeAutoloadYouTubeEmbed && activeAutoloadYouTubeEmbed !== embed) {
                return;
            }

            activeAutoloadYouTubeEmbed = embed;
        }

        const iframe = document.createElement("iframe");
        iframe.className = embed.dataset.frameClass || "absolute inset-0 h-full w-full";
        iframe.src = embed.dataset.src.replace("https://www.youtube.com/embed/", "https://www.youtube-nocookie.com/embed/");
        iframe.title = embed.dataset.title || "Video";
        iframe.loading = "eager";
        iframe.allow = "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share";
        iframe.referrerPolicy = "strict-origin-when-cross-origin";
        iframe.allowFullscreen = true;
        iframe.tabIndex = -1;
        iframe.setAttribute("frameborder", "0");
        iframe.addEventListener("error", () => handlePlayerFailure(embed), { once: true });

        embed.appendChild(iframe);
        embed.dataset.loaded = "true";
        embed.dataset.youtubeState = "loading";

        ensureYouTubeApi()
            .then(() => {
                if (!iframe.isConnected || embed.dataset.youtubeState === "error") {
                    return;
                }

                let hasPlayed = false;
                let player = null;

                player = new window.YT.Player(iframe, {
                    events: {
                        onReady: (event) => {
                            event.target.mute();

                            if (event.target.getPlayerState() === window.YT.PlayerState.PLAYING) {
                                hasPlayed = true;
                                embed.dataset.youtubeState = "playing";
                                setPosterVisible(embed, false);
                                return;
                            }

                            event.target.playVideo();
                        },
                        onStateChange: (event) => {
                            if (event.data !== window.YT.PlayerState.PLAYING) {
                                return;
                            }

                            hasPlayed = true;
                            embed.dataset.youtubeState = "playing";
                            setPosterVisible(embed, false);
                        },
                        onAutoplayBlocked: () => {
                            if (!hasPlayed) {
                                embed.dataset.youtubeState = "autoplay-blocked";
                                setPosterVisible(embed, true);
                            }
                        },
                        onError: () => handlePlayerFailure(embed, player),
                    },
                });

                embed.youtubePlayer = player;
            })
            .catch(() => handlePlayerFailure(embed));
    };

    const isVisible = (element) => {
        const style = window.getComputedStyle(element);

        return style.display !== "none" && style.visibility !== "hidden" && element.getClientRects().length > 0;
    };

    const requestPlayback = (embed) => {
        if (embed.youtubePlayer?.playVideo) {
            embed.youtubePlayer.mute();
            embed.youtubePlayer.playVideo();
            return;
        }

        loadEmbed(embed);
    };

    embeds.forEach((embed) => {
        embed.addEventListener("click", () => requestPlayback(embed));
        embed.addEventListener("keydown", (event) => {
            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                requestPlayback(embed);
            }
        });
    });

    const loadVisibleAutoplayEmbed = () => {
        const embed = Array.from(embeds).find((candidate) => candidate.dataset.autoload === "true" && isVisible(candidate));

        if (embed) {
            loadEmbed(embed);
        }
    };

    const scheduleAutoplay = () => {
        if ("requestIdleCallback" in window) {
            window.requestIdleCallback(loadVisibleAutoplayEmbed, { timeout: 1000 });
            return;
        }

        window.setTimeout(loadVisibleAutoplayEmbed, 250);
    };

    if (document.readyState === "complete") {
        scheduleAutoplay();
    } else {
        window.addEventListener("load", scheduleAutoplay, { once: true });
    }
}

function resetRecaptcha(form = null) {
    if (!window.grecaptcha?.reset) {
        return;
    }

    const widgets = form
        ? form.querySelectorAll("[data-recaptcha-widget]")
        : document.querySelectorAll("[data-recaptcha-widget]");

    widgets.forEach((widget) => {
        const widgetId = widget.dataset.widgetId;

        if (widgetId !== undefined) {
            window.grecaptcha.reset(Number(widgetId));
            return;
        }

        window.grecaptcha.reset();
    });
}

onPageReady(() => {
    initNavbarScroll();
    initNavbarActions();
    preloadSlickForLegacyCarousels();
    initDeferredCarousels();
    initVoucherGallery();
    initDeferredYouTubeEmbeds();
});

Alpine.data("inquiryModal", () => ({
    isOpen: false,
    isSubmitting: false,
    message: "",
    error: "",
    sourceUrl: window.location.href,
    itemTitle: "",
    itemImage: "",
    today: new Date().toISOString().slice(0, 10),
    reserveTime: "",
    selectedExperienceId: "",
    selectedOccasion: "",
    inquiryCategory: "general",
    inquirySource: "website",
    inquiryExperience: "general",
    defaultInquiryCategory: "general",
    trackedInquiryIds: new Set(),
    closeCountdown: 0,
    closeCountdownTimer: null,

    get isLateActivity() {
        const title = this.itemTitle.toLowerCase();

        return title.includes("dinner") || title.includes("night");
    },

    init() {
        this.defaultInquiryCategory = this.$el.dataset.inquiryCategory || "general";
        // Mark legacy text-based triggers before GTM evaluates link clicks.
        document.querySelectorAll("a, button").forEach((trigger) => {
            const label = trigger.textContent.trim().toLowerCase();
            if (!trigger.closest("[role='dialog']") && (label.includes("inquire") || label.includes("inquiry"))) {
                trigger.setAttribute("data-inquiry-button", "");
            }
        });
        document.addEventListener("click", (event) => {
            const trigger = event.target.closest("a, button");

            if (!trigger || trigger.closest("[role='dialog']")) {
                return;
            }

            const label = trigger.textContent.trim().toLowerCase();
            const opensInquiry =
                trigger.hasAttribute("data-inquiry-button") ||
                label.includes("inquire") ||
                label.includes("inquiry");

            if (!opensInquiry) {
                return;
            }

            event.preventDefault();
            this.open(trigger);
        });

        window.addEventListener("open-inquiry-modal", (event) => this.open(null, event.detail));
    },

    open(trigger = null, options = {}) {
        if (this.isOpen) return;
        this.setInquiryItem(trigger, options || {});
        this.clearCloseCountdown();
        this.isOpen = true;
        this.message = "";
        this.error = "";
        this.sourceUrl = window.location.href;

        if (this.isLateActivity && (!this.reserveTime || this.reserveTime < "16:00")) {
            this.reserveTime = "16:00";
        }

        document.documentElement.classList.add("overflow-hidden");
        document.body.classList.add("overflow-hidden");
        this.trackInquiry("inquiry_popup_open");
    },

    setInquiryItem(trigger, options = {}) {
        const container = trigger?.closest("section, article, main") || document;
        const triggerTitle = trigger?.dataset?.inquiryTitle?.trim();
        const triggerImage = trigger?.dataset?.inquiryImage?.trim();
        const triggerExperienceId = trigger?.dataset?.experienceId?.trim();
        const triggerOccasion = trigger?.dataset?.occasion?.trim();
        const heading =
            container.querySelector("h1") ||
            document.querySelector("h1") ||
            document.querySelector("meta[property='og:title']");
        const ogImage = document.querySelector("meta[property='og:image']");
        const image = container.querySelector("img") || document.querySelector("main img, section img");

        this.itemTitle =
            triggerTitle ||
            heading?.content ||
            heading?.textContent?.trim() ||
            document.title ||
            "Nandini Inquiry";

        this.itemImage = triggerImage || ogImage?.content || image?.currentSrc || image?.src || "";
        this.selectedExperienceId = options.experienceId || triggerExperienceId || "";
        this.selectedOccasion = options.occasion || triggerOccasion || "";
        const category = options.inquiryCategory || trigger?.dataset?.inquiryCategory;
        this.inquiryCategory = ["private_dining", "dining", "spa", "experience", "romantic_experience", "wedding", "general"].includes(category)
            ? category
            : this.defaultInquiryCategory;
        this.inquirySource = ({ private_dining: "dining", dining: "dining", spa: "spa", experience: "experiences", romantic_experience: "experiences", wedding: "wedding", general: "website" })[this.inquiryCategory] || "website";
        const experience = options.experience || trigger?.dataset?.inquiryExperience;
        this.inquiryExperience = /^[a-z][a-z0-9_]{0,100}$/.test(experience || "") ? experience : this.inquiryCategory;
    },

    close() {
        if (this.isSubmitting) {
            return;
        }

        this.clearCloseCountdown();
        this.isOpen = false;
        this.message = "";
        this.error = "";
        document.documentElement.classList.remove("overflow-hidden");
        document.body.classList.remove("overflow-hidden");
    },

    startCloseCountdown(seconds = 5) {
        this.clearCloseCountdown();
        this.closeCountdown = seconds;

        this.closeCountdownTimer = window.setInterval(() => {
            this.closeCountdown -= 1;

            if (this.closeCountdown <= 0) {
                this.close();
            }
        }, 1000);
    },

    clearCloseCountdown() {
        if (this.closeCountdownTimer) {
            window.clearInterval(this.closeCountdownTimer);
            this.closeCountdownTimer = null;
        }

        this.closeCountdown = 0;
    },

    trackInquiry(event, category = this.inquiryCategory) {
        const source = ({ private_dining: "dining", dining: "dining", spa: "spa", experience: "experiences", romantic_experience: "experiences", wedding: "wedding", general: "website" })[category];
        if (!source) return;
        // Only the pathname: no query strings, hash fragments or form values.
        const path = window.location.pathname || "/";
        try {
            window.dataLayer = window.dataLayer || [];
            window.dataLayer.push({
                event,
                ...(event === "inquiry_success" ? { lead_type: "inquiry" } : {}),
                inquiry_category: category,
                inquiry_source: source,
                experience: this.inquiryExperience,
                page_path: path,
            });
        } catch (error) {
            // Tracking must not interrupt inquiry behavior or override GTM consent.
        }
    },

    async submit(event) {
        if (this.isSubmitting) {
            return;
        }

        const form = event.target;
        this.isSubmitting = true;
        this.clearCloseCountdown();
        this.message = "";
        this.error = "";

        try {
            const response = await fetch(form.action, {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
                body: new FormData(form),
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                const firstError = data.errors
                    ? Object.values(data.errors).flat()[0]
                    : null;

                const statusMessage = {
                    419: "Your session expired. Refresh the page and try again.",
                    422: "Please check the form and try again.",
                    429: "Too many attempts. Please wait a moment and try again.",
                    500: "The server could not process your inquiry. Please try again later.",
                }[response.status];

                throw new Error(firstError || data.message || statusMessage || `Request failed (${response.status}).`);
            }

            if (data.success !== true) {
                throw new Error("The inquiry service did not confirm success. Please try again.");
            }

            if (form.hasAttribute("data-inquiry-form") && data.lead_type === "inquiry"
                && Number.isSafeInteger(data.inquiry_id) && data.inquiry_id > 0
                && ["private_dining", "dining", "spa", "experience", "romantic_experience", "wedding", "general"].includes(data.inquiry_category)
                && !this.trackedInquiryIds.has(data.inquiry_id)) {
                this.trackedInquiryIds.add(data.inquiry_id);
                this.trackInquiry("inquiry_success", data.inquiry_category);
            }

            this.message = data.message || "Thank you. Your inquiry has been sent.";
            form.reset();
            resetRecaptcha(form);
            this.startCloseCountdown(5);
        } catch (error) {
            this.error = error instanceof TypeError
                ? "Unable to contact the inquiry service. Check your connection and try again."
                : error.message || "We could not send your inquiry. Please try again.";
            resetRecaptcha(form);
        } finally {
            this.isSubmitting = false;
        }
    },
}));

Alpine.data("redemptionModal", () => ({
    isOpen: false,
    isSubmitting: false,
    actionUrl: "",
    rewardTitle: "",
    rewardPoints: "",
    today: new Date().toISOString().slice(0, 10),

    init() {
        document.addEventListener("click", (event) => {
            const trigger = event.target.closest("[data-reward-redeem-button]");

            if (!trigger || trigger.closest("[role='dialog']")) {
                return;
            }

            event.preventDefault();
            this.open(trigger);
        });
    },

    open(trigger) {
        this.actionUrl = trigger.dataset.redeemAction || "";
        this.rewardTitle = trigger.dataset.rewardTitle || "Selected Reward";
        this.rewardPoints = trigger.dataset.rewardPoints || "";
        this.isSubmitting = false;
        this.isOpen = true;

        document.documentElement.classList.add("overflow-hidden");
        document.body.classList.add("overflow-hidden");
    },

    close() {
        if (this.isSubmitting) {
            return;
        }

        this.isOpen = false;
        this.actionUrl = "";
        this.rewardTitle = "";
        this.rewardPoints = "";
        document.documentElement.classList.remove("overflow-hidden");
        document.body.classList.remove("overflow-hidden");
    },
}));

Alpine.data("voucherFilters", (pageSize = 9) => ({
    query: "",
    category: "",
    sort: "price-asc",
    visibleCount: pageSize,
    matchCount: 0,
    items: [],

    init() {
        this.items = [...(this.$refs.grid?.children ?? [])].map((element, position) => ({
            element,
            position,
            title: element.dataset.title,
            search: element.dataset.search,
            category: element.dataset.category,
            price: Number(element.dataset.price),
        }));

        ["query", "category", "sort"].forEach((key) =>
            this.$watch(key, () => {
                this.visibleCount = pageSize;
                this.apply();
            }),
        );
        this.$watch("visibleCount", () => this.apply());
        this.apply();
    },

    apply() {
        const matches = filterVouchers(this.items, this);
        this.matchCount = matches.length;
        this.items.forEach(({ element }) => (element.style.display = "none"));

        // Cards are moved, not just restyled, so keyboard order follows the screen.
        matches.forEach(({ element }, index) => {
            element.style.display = index < this.visibleCount ? "" : "none";
            this.$refs.grid.append(element);
        });
    },

    showMore() {
        this.visibleCount += pageSize;
    },

    clearFilters() {
        this.query = "";
        this.category = "";
    },
}));

Alpine.start();
