package com.safeg.utils;

import java.util.Locale;

/** Allow-listed visitor messages. Never return an untrusted server/SDK string. */
public final class KioskErrorMessages {
    private KioskErrorMessages() {}

    public static String network(int code, String fallback) {
        if (code == 0) return "Unable to connect. Please try again.";
        if (code == 408 || code == 504) return "The server took too long to respond. Please try again.";
        if (code == 401) return "Your session has expired. Please restart this visit.";
        if (code == 403) return "This action is not available.";
        if (code == 429) return "Too many requests. Please wait and try again.";
        if (code >= 500) return "Server unavailable. Please try again later.";
        return fallback;
    }

    public static String friendly(String raw) {
        String[] authored = {
            "Card dispenser is unavailable.", "Unable to dispense card.", "Unable to assign card.",
            "Unable to confirm registration status.", "Server unavailable. Please try again later.",
            "The server took too long to respond. Please try again.",
            "Your session has expired. Please restart this visit.", "This action is not available.",
            "Too many requests. Please wait and try again.", "Unable to clear saved faces.",
            "The card dispenser is out of cards."
        };
        for (String message : authored) if (message.equals(raw)) return message;
        String text = raw == null ? "" : raw.trim().toLowerCase(Locale.ROOT);
        if (text.startsWith("card dispenser error") || text.contains("dispenser not connected")) return "Card dispenser is unavailable.";
        if (text.contains("dispense failed")) return "Unable to dispense card.";
        if (text.contains("card") && (text.contains("already in use") || text.contains("in_use"))) return "This card is already in use.";
        if (text.contains("card not available")) return "This card is unavailable.";
        if (text.contains("card not found")) return "Card not found. Please try another card.";
        if (text.contains("card expired")) return "This card has expired.";
        if (text.contains("invalid card")) return "This card is invalid.";
        if (text.contains("assign card")) return "Unable to assign card.";
        if (text.contains("qr") && (text.contains("invalid") || text.contains("expired"))) return "QR code is invalid or expired.";
        if (text.contains("no qr code detected")) return "No QR code detected. Please scan again.";
        if (text.contains("no visitor found")) return "Invitation not found.";
        if (text.contains("network") || text.contains("unable to connect")) return "Unable to connect. Please try again.";
        if (text.contains("field config")) return "Unable to load the form. Please try again.";
        if (text.contains("config")) return "Unable to load kiosk settings. Please try again.";
        if (text.contains("no companies found")) return "No companies found.";
        if (text.contains("failed to load")) {
            if (text.contains("countries")) return "Unable to load countries. Please try again.";
            if (text.contains("sub locations")) return "Unable to load sublocations. Please try again.";
            if (text.contains("locations")) return "Unable to load locations. Please try again.";
            if (text.contains("reasons")) return "Unable to load visit reasons. Please try again.";
            if (text.contains("visitor types")) return "Unable to load visitor types. Please try again.";
            if (text.contains("companies")) return "Unable to load companies. Please try again.";
        }
        if (text.contains("error loading details")) return "Unable to load visitor details. Please try again.";
        if (text.contains("saving image") || text.contains("upload photo")) return "Unable to upload photo. Please try again.";
        if (text.contains("library not available")) return "Face verification is unavailable.";
        if (text.contains("no image available")) return "No photo available. Please take a photo again.";
        if (text.contains("failed to save face")) return "Unable to save your photo. Please try again.";
        if (text.contains("registration")) return "Unable to complete registration.";
        if (text.contains("no records found")) return "No matching record found.";
        if (text.contains("vvip is not enabled")) return "VVIP registration is not available on this kiosk.";
        // Known messages we authored may pass through; backend text never does.
        String[] safe = {
            "Unable to connect. Please try again.", "Server unavailable. Please try again later.",
            "Unable to verify QR code. Please try again.", "Unable to load hosts. Please try again.",
            "Unable to confirm registration status.", "Unable to load the form. Please try again.",
            "Unable to read MyKad. Try again or enter details manually.",
            "Unable to process your photo. Please try again.",
            "Camera access is required to continue.", "Unable to load vaccine types. Please try again."
        };
        for (String message : safe) if (message.equals(raw)) return message;
        return "Something went wrong. Please try again later.";
    }
}
