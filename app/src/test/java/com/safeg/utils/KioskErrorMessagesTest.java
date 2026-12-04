package com.safeg.utils;

import org.junit.Test;
import static org.junit.Assert.*;

public class KioskErrorMessagesTest {
    @Test public void rawServerDetailsNeverReachTheVisitor() {
        assertEquals("Something went wrong. Please try again later.",
            KioskErrorMessages.friendly("{\"status\":404,\"trace\":\"/server/private/file.php\"}"));
        assertEquals("Something went wrong. Please try again later.", KioskErrorMessages.friendly(null));
        assertFalse(KioskErrorMessages.friendly("Card Dispenser Error: /dev/ttyS1 failed").contains("ttyS1"));
    }
    @Test public void networkFailureIsNotAnInvalidQr() {
        assertEquals("Unable to connect. Please try again.", KioskErrorMessages.network(0, "Unable to verify QR code. Please try again."));
        assertEquals("Server unavailable. Please try again later.", KioskErrorMessages.network(503, "QR code is invalid or expired."));
        assertEquals("Unable to verify QR code. Please try again.", KioskErrorMessages.network(404, "Unable to verify QR code. Please try again."));
    }
    @Test public void registrationUncertaintyIsPreserved() {
        assertEquals("Unable to confirm registration status.", KioskErrorMessages.friendly("Unable to confirm registration status."));
    }
    @Test public void cardsAndDropdownsUsePlainLanguage() {
        assertEquals("This card is already in use.", KioskErrorMessages.friendly("Card Already In Use"));
        assertEquals("Unable to load visitor types. Please try again.", KioskErrorMessages.friendly("Failed to Load Visitor Types"));
        assertEquals("The card dispenser is out of cards.", KioskErrorMessages.friendly("The card dispenser is out of cards."));
    }
}
