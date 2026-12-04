package com.safeg.offline

import android.content.Context
import org.json.JSONArray
import org.json.JSONObject

object OfflineRegistrationQueue {
    private const val PREF_NAME = "safeg_offline_queue"
    private const val KEY_PENDING = "pending_registrations"

    @Synchronized
    fun enqueue(context: Context, payload: JSONObject): Int {
        val prefs = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
        val list = JSONArray(prefs.getString(KEY_PENDING, "[]"))
        val record = JSONObject()
            .put("id", System.currentTimeMillis())
            .put("createdAt", System.currentTimeMillis())
            .put("payload", payload)
        list.put(record)
        prefs.edit().putString(KEY_PENDING, list.toString()).apply()
        return list.length()
    }

    @Synchronized
    fun getPending(context: Context): List<JSONObject> {
        val prefs = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
        val list = JSONArray(prefs.getString(KEY_PENDING, "[]"))
        val records = ArrayList<JSONObject>()
        for (i in 0 until list.length()) {
            list.optJSONObject(i)?.let { records.add(it) }
        }
        return records
    }

    @Synchronized
    fun replacePending(context: Context, records: List<JSONObject>) {
        val list = JSONArray()
        records.forEach { list.put(it) }
        context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
            .edit()
            .putString(KEY_PENDING, list.toString())
            .apply()
    }

    fun count(context: Context): Int = getPending(context).size
}
