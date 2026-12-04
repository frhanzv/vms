package com.safeg.utils

import android.content.Context
import android.os.Build
import com.google.android.gms.tasks.Tasks
import com.google.firebase.firestore.FieldValue
import com.google.firebase.firestore.FirebaseFirestore
import com.google.firebase.firestore.SetOptions
import com.google.firebase.firestore.Source
import java.util.UUID
import java.util.concurrent.TimeUnit

class KioskDeviceApprovalManager(private val context: Context) {
    private val db = FirebaseFirestore.getInstance()
    private val prefs = context.getSharedPreferences(PREFS_NAME, Context.MODE_PRIVATE)

    val deviceId: String
        get() {
            val existing = prefs.getString(KEY_DEVICE_ID, null)
            if (!existing.isNullOrBlank()) return existing

            val created = UUID.randomUUID().toString()
            prefs.edit().putString(KEY_DEVICE_ID, created).apply()
            return created
        }

    fun registerOrCheckDevice(): Boolean {
        ensureDeviceExists()

        val snapshot = Tasks.await(
            db.collection(DEVICE_COLLECTION).document(deviceId).get(Source.SERVER),
            15,
            TimeUnit.SECONDS
        )

        val approved = snapshot.getBoolean("approved") == true
        if (approved) updateLastSeen()
        return approved
    }

    fun deviceDisplayInfo(): String {
        return "Device ID:\n$deviceId\n\nModel: ${Build.MODEL}\nBrand: ${Build.BRAND}\nDevice: ${Build.DEVICE}"
    }

    private fun ensureDeviceExists() {
        val deviceRef = db.collection(DEVICE_COLLECTION).document(deviceId)
        val snapshot = Tasks.await(deviceRef.get(Source.SERVER), 15, TimeUnit.SECONDS)
        val payload = devicePayload(snapshot.exists())

        Tasks.await(deviceRef.set(payload, SetOptions.merge()), 15, TimeUnit.SECONDS)
    }

    private fun updateLastSeen() {
        Tasks.await(
            db.collection(DEVICE_COLLECTION).document(deviceId).set(
                mapOf("last_login" to FieldValue.serverTimestamp()),
                SetOptions.merge()
            ),
            15,
            TimeUnit.SECONDS
        )
    }

    private fun devicePayload(exists: Boolean): Map<String, Any?> {
        val payload = mutableMapOf<String, Any?>(
            "app" to "kiosk",
            "brand" to Build.BRAND,
            "device" to Build.DEVICE,
            "hardware" to Build.HARDWARE,
            "id" to Build.ID,
            "last_login" to FieldValue.serverTimestamp(),
            "model" to Build.MODEL,
            "platform" to "android",
            "product" to Build.PRODUCT
        )

        if (!exists) {
            payload["approved"] = false
            payload["created_at"] = FieldValue.serverTimestamp()
        }

        return payload
    }

    private companion object {
        const val PREFS_NAME = "safeg_kiosk_device"
        const val KEY_DEVICE_ID = "device_id"
        const val DEVICE_COLLECTION = "device_ids"
    }
}

