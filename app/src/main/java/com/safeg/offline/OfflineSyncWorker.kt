package com.safeg.offline

import android.content.Context
import android.util.Log
import androidx.work.BackoffPolicy
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import com.safeg.Constants
import com.safeg.utils.SslUtils
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.MediaType
import okhttp3.Request
import okhttp3.RequestBody
import java.util.concurrent.TimeUnit

class OfflineSyncWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result = withContext(Dispatchers.IO) {
        val pending = OfflineRegistrationQueue.getPending(applicationContext)
        if (pending.isEmpty()) return@withContext Result.success()

        val client = SslUtils.trustAllClient().newBuilder()
            .connectTimeout(60, TimeUnit.SECONDS)
            .readTimeout(60, TimeUnit.SECONDS)
            .writeTimeout(60, TimeUnit.SECONDS)
            .build()
        val remaining = ArrayList<org.json.JSONObject>()
        var anyFailed = false

        for (record in pending) {
            try {
                val payload = record.optJSONObject("payload") ?: continue
                val body = RequestBody.create(
                    MediaType.parse("application/json"),
                    payload.toString()
                )
                val request = Request.Builder()
                    .url(Constants.visitorPassRegistrationLite)
                    .post(body)
                    .addHeader("Accept", "application/json")
                    .build()
                val response = client.newCall(request).execute()
                val responseBody = response.body()?.string().orEmpty()

                if (response.isSuccessful && isSuccessResponse(responseBody)) {
                    Log.d("OfflineSync", "Synced offline registration ${record.optLong("id")}")
                } else {
                    anyFailed = true
                    remaining.add(record)
                    Log.e("OfflineSync", "Sync failed ${response.code()}: $responseBody")
                }
            } catch (e: Exception) {
                anyFailed = true
                remaining.add(record)
                Log.e("OfflineSync", "Sync exception: ${e.message}")
            }
        }

        OfflineRegistrationQueue.replacePending(applicationContext, remaining)
        if (anyFailed) Result.retry() else Result.success()
    }

    private fun isSuccessResponse(text: String): Boolean {
        if (text.isBlank()) return false
        return try {
            val json = org.json.JSONObject(text)
            val status = json.optString("status")
            status.equals("success", ignoreCase = true) || status.equals("OK", ignoreCase = true)
        } catch (_: Exception) {
            false
        }
    }

    companion object {
        fun schedule(context: Context) {
            val constraints = Constraints.Builder()
                .setRequiredNetworkType(NetworkType.CONNECTED)
                .build()
            val request = OneTimeWorkRequestBuilder<OfflineSyncWorker>()
                .setConstraints(constraints)
                .setBackoffCriteria(BackoffPolicy.EXPONENTIAL, 30, TimeUnit.SECONDS)
                .build()
            WorkManager.getInstance(context).enqueueUniqueWork(
                "kiosk_offline_sync",
                ExistingWorkPolicy.REPLACE,
                request
            )
        }
    }
}
