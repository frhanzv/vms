package com.safeg

import android.content.Context

object Constants {

    private const val PREFS_NAME = "vms_prefs"
    private const val KEY_BASE_URL = "base_url"
    private const val KEY_CLIENT_ID = "client_id"

    //var base_url: String = "http://192.168.0.214:8080"
    // var base_url: String = "http://192.168.100.196:8081"
    // var base_url: String = "https://4302-202-184-32-181.ngrok-free.app/"
    var base_url: String = "http://192.168.100.196:8081"
    var clientId: Int = 0
    //var base_url: String = "http://192.168.100.243:8080"
//    var base_url: String = "http://educational-advances-grace-journalism.trycloudflare.com"
    var url = java.net.URL(base_url)
    var laravel_url = ""

    var getLocationAccessList = ""
    var getActiveSubLocationAssetList = ""
    var getStateByCountry = ""
    var getCityByState = ""
    var getActiveVehicleType = ""
    var getActiveLicenseList = ""
    var getActiveVaccineList = ""
    var visitorPassRegistration = ""
    var getModuleConfig = ""
    var getActiveCountry = ""
    var visitorPassRegistrationLite = ""
    var getStaffPassByStaffNoOrName = ""
    var getVisitorPassByStaffNoOrName = ""
    var insertVendorPassCard = ""
    var decrypt = ""
    var getClients = ""
    var getCompanies = ""
    var getVisitReasons = ""
    var getdetails = ""
    var uploadVendorPassPhotoMobile = ""
    var visitorTypes = ""

    val date_format = "yyyy-MM-dd"

    init {
        loadBaseUrl()
        refreshUrls()
    }

    private fun loadBaseUrl() {
        val prefs = MyApp.context?.getSharedPreferences(PREFS_NAME, Context.MODE_PRIVATE)
        val saved = prefs?.getString(KEY_BASE_URL, null)
        if (!saved.isNullOrBlank()) {
            base_url = saved
        }
        clientId = prefs?.getInt(KEY_CLIENT_ID, 0) ?: 0
    }

    fun saveBaseUrl(newUrl: String) {
        base_url = normalizeBaseUrl(newUrl)
        MyApp.context
            ?.getSharedPreferences(PREFS_NAME, Context.MODE_PRIVATE)
            ?.edit()
            ?.putString(KEY_BASE_URL, base_url)
            ?.apply()
        refreshUrls()
    }

    fun saveServerConfig(newUrl: String, newClientId: Int) {
        base_url = normalizeBaseUrl(newUrl)
        clientId = newClientId.coerceAtLeast(0)
        MyApp.context
            ?.getSharedPreferences(PREFS_NAME, Context.MODE_PRIVATE)
            ?.edit()
            ?.putString(KEY_BASE_URL, base_url)
            ?.putInt(KEY_CLIENT_ID, clientId)
            ?.apply()
        refreshUrls()
    }

    fun normalizeBaseUrl(raw: String): String {
        var value = raw.trim().trimEnd('/')
        value = when {
            value.startsWith("ttp://", ignoreCase = true) -> "h$value"
            value.startsWith("ttps://", ignoreCase = true) -> "h$value"
            !value.startsWith("http://", ignoreCase = true) &&
                !value.startsWith("https://", ignoreCase = true) -> "http://$value"
            else -> value
        }

        if (value.contains(".ngrok-free.dev", ignoreCase = true) &&
            value.startsWith("http://", ignoreCase = true)
        ) {
            value = "https://${value.substringAfter("://")}"
        }

        return value
    }

    fun refreshUrls() {
        url = java.net.URL(base_url)
        // ✅ laravel_url = base_url — VMS now handles decrypt + visitor-types on same port
        laravel_url = base_url
        getLocationAccessList = "$base_url/api/admin/locationAccess/active"
        getActiveSubLocationAssetList = "$base_url/api/admin/subLocationAccess/active"
        getStateByCountry = "$base_url/api/admin/state/country/"
        getCityByState = "$base_url/api/admin/city/state/"
        getActiveVehicleType = "$base_url/api/admin/vinType/active/all"
        getActiveLicenseList = "$base_url/api/admin/licenseClass/active"
        getActiveVaccineList = "$base_url/api/admin/vaccineType/active"
        visitorPassRegistration = "$base_url/api/vendorpass/doVisitorPassReqMobile"
        visitorPassRegistrationLite = "$base_url/api/vendorpass/doVisitorPassReqMobile"
        getModuleConfig = "$base_url/api/admin/moduleConfig/getByProject" +
            if (clientId > 0) "?client_id=$clientId" else ""
        getActiveCountry = "$base_url/api/admin/country/active"
        getStaffPassByStaffNoOrName = "$base_url/api/user/getStaffPassByStaffNoOrName"
        getVisitorPassByStaffNoOrName = "$base_url/api/user/getVisitorPassByStaffNoOrName"
        insertVendorPassCard = "$base_url/api/vendorpass/insertVendorPassCard"
        decrypt = "$laravel_url/decrypt"
        visitorTypes = "$laravel_url/vms/api/visitor-types"
        getClients = "$base_url/api/admin/clients/all"
        getCompanies = "$base_url/api/admin/campanies/all"
        getVisitReasons = "$base_url/api/vendorpass/getVisitReasonList?page=0&pageSize=20"
        getdetails = "$base_url/api/vendorpass/checkICExist"
        uploadVendorPassPhotoMobile = "$base_url/api/vendorpass/uploadVendorPassPhotoMobile"
    }
}
