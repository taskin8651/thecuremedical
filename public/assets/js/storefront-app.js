(() => {
  "use strict";

  const dialog = document.getElementById("storefront-app");
  if (!dialog || typeof dialog.showModal !== "function") return;

  const installButton = dialog.querySelector("[data-install-app]");
  const installStatus = dialog.querySelector("[data-install-status]");
  const notificationButton = dialog.querySelector("[data-notification-app]");
  const notificationStatus = dialog.querySelector("[data-notification-status]");
  const locationStatus = dialog.querySelector("[data-location-status]");
  const notice = document.getElementById("storefront-notice");
  const installNotice = notice?.dataset.installNotice === "1";
  const noticeInstallButton = notice?.querySelector("[data-notice-install]");
  const noticeInstallStatus = notice?.querySelector("[data-notice-install-status]");
  const standalone = window.matchMedia("(display-mode: standalone)");
  let installPrompt;
  let installed = standalone.matches || navigator.standalone === true;
  let worker;
  let noticeReady = document.readyState === "complete";
  let noticeShown = false;

  if (window.isSecureContext && "serviceWorker" in navigator) {
    worker = navigator.serviceWorker.register(dialog.dataset.worker).catch(() => null);
  }

  function showInstallState() {
    installButton.disabled = installed || !window.isSecureContext;
    installButton.textContent = installed ? "Installed" : "Install app";
    installStatus.textContent = installed ? "The app is installed on this device." : "";
    if (!window.isSecureContext) installStatus.textContent = "Open the secure website to install the app.";
  }

  function showNotice() {
    if (!notice || !noticeReady || noticeShown || (installNotice && (installed || !installPrompt))) return;
    if (document.querySelector("dialog[open]")) return;

    const key = `cure.notice.${notice.dataset.noticeRevision}`;
    try {
      if (sessionStorage.getItem(key)) return;
    } catch {
      // The notice can still open once on this page when storage is blocked.
    }

    notice.showModal();
    noticeShown = true;
    try {
      sessionStorage.setItem(key, "1");
    } catch {
      // Continue without remembering it across navigation.
    }
  }

  function markInstalled() {
    installed = true;
    installPrompt = undefined;
    if (installNotice && notice.open) notice.close();
    showInstallState();
  }

  function showNotificationState() {
    const state = window.Notification?.permission;
    notificationButton.disabled = !window.isSecureContext || !state || state === "denied";
    notificationButton.textContent = state === "granted" ? "Send test" : "Allow notifications";
    notificationStatus.textContent = ({
      granted: "Allowed. You can send a test.",
      denied: "Blocked. You can change access in your browser’s site settings.",
      default: "Your browser will ask before allowing notifications."
    })[state] || "Notifications are unavailable in this browser.";
  }

  async function showLocationState() {
    const description = "Optional at checkout for home delivery.";
    locationStatus.textContent = description;
    if (!window.isSecureContext || !navigator.geolocation) {
      locationStatus.textContent = "Location access is unavailable in this browser.";
      return;
    }
    try {
      const permission = await navigator.permissions?.query({ name: "geolocation" });
      if (permission?.state === "denied") locationStatus.textContent = "Blocked. You can enter the delivery address manually.";
      if (permission?.state === "granted") locationStatus.textContent = "Allowed. You can choose to share it at checkout.";
    } catch {
      // Some browsers expose geolocation without supporting permission queries.
    }
  }

  window.addEventListener("beforeinstallprompt", event => {
    event.preventDefault();
    if (installed) return;
    installPrompt = event;
    showNotice();
  });

  window.addEventListener("appinstalled", markInstalled);
  standalone.addEventListener?.("change", event => {
    if (event.matches) markInstalled();
  });

  if (noticeReady) showNotice();
  else document.addEventListener("DOMContentLoaded", () => {
    noticeReady = true;
    showNotice();
  }, { once: true });

  notice?.addEventListener("click", event => {
    if (event.target === notice) notice.close();
  });

  function openSettings() {
    showInstallState();
    showNotificationState();
    showLocationState();
    dialog.showModal();
  }

  document.querySelectorAll("[data-open-storefront-app]").forEach(button => {
    button.hidden = false;
    button.addEventListener("click", () => {
      const menu = button.closest(".offcanvas.show");
      const offcanvas = menu && window.bootstrap?.Offcanvas.getInstance(menu);
      if (!offcanvas) {
        openSettings();
        return;
      }
      menu.addEventListener("hidden.bs.offcanvas", openSettings, { once: true });
      offcanvas.hide();
    });
  });

  async function requestInstall(button, status) {
    if (!installPrompt) {
      status.textContent = navigator.standalone !== undefined
        ? "Open Share, then choose Add to Home Screen."
        : "Open your browser menu and choose Install app or Add to Home Screen if available.";
      return;
    }

    const prompt = installPrompt;
    installPrompt = undefined;
    button.disabled = true;
    try {
      const choice = await prompt.prompt() || await prompt.userChoice;
      if (choice?.outcome === "accepted") {
        markInstalled();
      } else if (noticeInstallButton === button && notice.open) {
        notice.close();
      }
    } catch {
      status.textContent = "Installation is unavailable here. Try your browser’s install menu.";
    } finally {
      button.disabled = installed;
    }
  }

  installButton.addEventListener("click", () => requestInstall(installButton, installStatus));
  noticeInstallButton?.addEventListener("click", () => requestInstall(noticeInstallButton, noticeInstallStatus));

  notificationButton.addEventListener("click", async () => {
    notificationButton.disabled = true;
    let message;
    try {
      if (Notification.permission !== "granted") {
        await Notification.requestPermission();
      } else {
        const registration = await worker;
        if (registration?.active) {
          await registration.showNotification(dialog.dataset.appName, { body: "App notifications are working." });
        } else {
          new Notification(dialog.dataset.appName, { body: "App notifications are working." });
        }
        message = "Test notification sent.";
      }
    } catch {
      message = "A test notification is unavailable here. Check your browser’s notification settings.";
    } finally {
      showNotificationState();
      if (message) notificationStatus.textContent = message;
    }
  });
})();
