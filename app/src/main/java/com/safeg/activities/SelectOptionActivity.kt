package com.safeg.activities

import android.content.DialogInterface
import android.content.Intent
import android.net.ConnectivityManager
import android.os.Bundle
import android.view.View
import android.view.ViewGroup
import android.widget.ArrayAdapter
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.Spinner
import android.widget.TextView
import android.text.InputType
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import com.androidnetworking.AndroidNetworking
import com.androidnetworking.common.Priority
import com.androidnetworking.error.ANError
import com.androidnetworking.interfaces.ParsedRequestListener
import com.awesomedialog.blennersilva.awesomedialoglibrary.AwesomeInfoDialog
import com.awesomedialog.blennersilva.awesomedialoglibrary.AwesomeProgressDialog
import com.awesomedialog.blennersilva.awesomedialoglibrary.interfaces.Closure
import com.safeg.Constants
import com.safeg.R
import com.safeg.StaticData
import com.safeg.databinding.ActivitySelectOptionBinding
import com.safeg.models.DoVisitorPassReqMobile
import com.safeg.models.GetConfigResponseItem
import com.safeg.utils.Common
import com.safeg.utils.KioskDialogs
import com.safeg.utils.SslUtils
import android.content.pm.PackageManager
import com.androidnetworking.interfaces.JSONObjectRequestListener
import org.json.JSONObject
import android.os.Handler

class SelectOptionActivity : AppCompatActivity(), View.OnClickListener {

    private val PERMISSIONS_REQUEST = 1001
    private lateinit var binding: ActivitySelectOptionBinding
    private val configRefreshHandler = Handler()
    private val configRefreshRunnable = object : Runnable {
        override fun run() {
            invokeConfigApiSilent()
            configRefreshHandler.postDelayed(this, 30000)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivitySelectOptionBinding.inflate(layoutInflater)
        setContentView(binding.root)
        setListeners()
        requestPermissions(false)
    }

    private fun isNetworkAvailable(): Boolean {
        val cm = getSystemService("connectivity") as ConnectivityManager
        val activeNetworkInfo = cm.activeNetworkInfo
        return activeNetworkInfo != null && activeNetworkInfo.isConnected
    }

    private fun invokeConfigApi() {
        if (!isNetworkAvailable()) {
            KioskDialogs.show(this, "Connection error", "Unable to connect. Please try again.", "Try Again", { invokeConfigApi() }, "Back", null)
            return
        }
        val pDialog = AwesomeProgressDialog(this).apply {
            setCancelable(false); setTitle("Please wait"); setMessage(""); setColoredCircle(R.color.pherosi); show()
        }
        Thread {
            AndroidNetworking.initialize(applicationContext, SslUtils.trustAllClient())
            runOnUiThread {
                AndroidNetworking.get(Constants.getModuleConfig)
                    .setTag(Constants.getModuleConfig)
                    .setPriority(Priority.HIGH)
                    .addHeaders("ngrok-skip-browser-warning", "true")
                    .addHeaders("Accept", "application/json")
                    .build()
                    .getAsJSONObject(object : JSONObjectRequestListener {
                        override fun onResponse(response: JSONObject) {
                            pDialog.hide()
                            android.util.Log.d("CONFIG", response.toString())
                            val data = response.optJSONObject("data")
                            if (data != null) {
                                StaticData.moduleConfig.walkIn = data.optBoolean("walk_in", true)
                                StaticData.moduleConfig.invitation = data.optBoolean("invitation", true)
                                StaticData.moduleConfig.collectCard = data.optBoolean("collect_card", true)
                                StaticData.moduleConfig.vvip = data.optBoolean("vvip", true)
                                StaticData.moduleConfig.vpOCR = data.optBoolean("vpOCR", true)
                                StaticData.moduleConfig.vpFacial = data.optBoolean("vpFacial", true)
                                val visitorFieldsObj = data.optJSONObject("visitor_fields")
                                StaticData.visitorFieldsJson = visitorFieldsObj?.toString() ?: "{}"
                                android.util.Log.d("APPLY_FIELDS", "saved visitorFields: ${StaticData.moduleConfig.visitorFields}") // ✅ add
                                android.util.Log.d("APPLY_FIELDS", "moduleConfig hashCode: ${StaticData.moduleConfig.hashCode()}") // ✅ add
                                applyFeatureFlags()
                            } else {
                                Common.showToast(this@SelectOptionActivity, "Config Error: Invalid response", Common.ToastType.ERROR)
                            }
                        }
                        override fun onError(anError: ANError) {
                            pDialog.hide()
                            KioskDialogs.network(this@SelectOptionActivity, anError, "Unable to load kiosk settings. Please try again.", { invokeConfigApi() })
                        }
                    })
            }
        }.start()
    }

    private fun invokeConfigApiSilent() {
        if (!isNetworkAvailable()) return
        Thread {
            AndroidNetworking.initialize(applicationContext, SslUtils.trustAllClient())
            runOnUiThread {
                AndroidNetworking.get(Constants.getModuleConfig)
                    .setTag(Constants.getModuleConfig)
                    .setPriority(Priority.HIGH)
                    .addHeaders("ngrok-skip-browser-warning", "true")
                    .addHeaders("Accept", "application/json")
                    .build()
                    .getAsJSONObject(object : JSONObjectRequestListener {
                        override fun onResponse(response: JSONObject) {
                            val data = response.optJSONObject("data") ?: return
                            StaticData.moduleConfig.walkIn = data.optBoolean("walk_in", true)
                            StaticData.moduleConfig.invitation = data.optBoolean("invitation", true)
                            StaticData.moduleConfig.collectCard = data.optBoolean("collect_card", true)
                            StaticData.moduleConfig.vvip = data.optBoolean("vvip", true)
                            StaticData.moduleConfig.vpOCR = data.optBoolean("vpOCR", true)
                            StaticData.moduleConfig.vpFacial = data.optBoolean("vpFacial", true)
                            val visitorFieldsObj = data.optJSONObject("visitor_fields")
                            StaticData.visitorFieldsJson = visitorFieldsObj?.toString() ?: "{}"
                            applyFeatureFlags()
                        }
                        override fun onError(anError: ANError) {}
                    })
            }
        }.start()
    }

    private fun applyFeatureFlags() {
        binding.rlMalaysianPr.visibility = if (StaticData.moduleConfig.invitation) View.VISIBLE else View.GONE
        binding.rlForeigner.visibility = if (StaticData.moduleConfig.walkIn) View.VISIBLE else View.GONE
        binding.rlCollect.visibility = if (StaticData.moduleConfig.collectCard) View.VISIBLE else View.GONE
    }

    private fun setListeners() {
        binding.rlForeigner.setOnClickListener(this)
        binding.rlCollect.setOnClickListener(this)
        binding.rlMalaysianPr.setOnClickListener(this)
        binding.logoSafeG.setOnLongClickListener {
            showIpSetDialog()
            true
        }
    }

    private fun showIpSetDialog() {
        val editText = EditText(this)
        editText.hint = "Server URL"
        editText.setText(Constants.base_url)
        editText.inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI
        val companySpinner = Spinner(this)
        val clientList = ArrayList<Company>()
        val companyNames = ArrayList<String>()
        companyNames.add("Load companies first")
        companySpinner.adapter = makeCompanyAdapter(companyNames)
        val padding = resources.getDimensionPixelSize(com.intuit.sdp.R.dimen._16sdp)
        editText.setPadding(padding, padding, padding, padding)
        companySpinner.setPadding(padding, padding, padding, padding)
        val fields = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            addView(editText)
            addView(companySpinner)
        }

        val dialog = AlertDialog.Builder(this)
            .setTitle("Set Server IP / Base URL")
            .setMessage("Enter the server URL, load companies, then choose the kiosk company.")
            .setView(fields)
            .setCancelable(false)
            .setPositiveButton("Save") { dialog, _ ->
                val url = Constants.normalizeBaseUrl(editText.text.toString())
                if (url.isEmpty()) {
                    Common.showToast(this, "Base URL cannot be empty", Common.ToastType.WARNING)
                    return@setPositiveButton
                }
                val selectedIndex = companySpinner.selectedItemPosition
                val clientId = clientList.getOrNull(selectedIndex)?.id?.toIntOrNull() ?: 0
                if (clientId <= 0) {
                    Common.showToast(this, "Please select a company", Common.ToastType.WARNING)
                    return@setPositiveButton
                }
                Constants.saveServerConfig(url, clientId)
                Common.showToast(this, "Server saved for ${companyNames.getOrNull(selectedIndex) ?: "company"}", Common.ToastType.SUCCESS)
                invokeConfigApi()
                dialog.dismiss()
            }
            .setNeutralButton("Load Companies", null)
            .setNegativeButton("Cancel") { dialog, _ -> dialog.dismiss() }
            .create()

        dialog.setOnShowListener {
            dialog.getButton(AlertDialog.BUTTON_NEUTRAL).setOnClickListener {
                loadClientCompanies(editText.text.toString(), companySpinner, clientList, companyNames)
            }
            dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                val url = Constants.normalizeBaseUrl(editText.text.toString())
                if (url.isEmpty()) {
                    Common.showToast(this, "Base URL cannot be empty", Common.ToastType.WARNING)
                    return@setOnClickListener
                }
                val selectedIndex = companySpinner.selectedItemPosition
                val clientId = clientList.getOrNull(selectedIndex)?.id?.toIntOrNull() ?: 0
                if (clientId <= 0) {
                    Common.showToast(this, "Please select a company", Common.ToastType.WARNING)
                    return@setOnClickListener
                }
                Constants.saveServerConfig(url, clientId)
                Common.showToast(this, "Server saved for ${companyNames.getOrNull(selectedIndex) ?: "company"}", Common.ToastType.SUCCESS)
                invokeConfigApi()
                dialog.dismiss()
            }
            loadClientCompanies(editText.text.toString(), companySpinner, clientList, companyNames)
        }
        dialog.show()
    }

    private fun makeCompanyAdapter(items: ArrayList<String>): ArrayAdapter<String> {
        return object : ArrayAdapter<String>(this, android.R.layout.simple_spinner_item, items) {
            override fun getView(position: Int, convertView: View?, parent: ViewGroup): View {
                val view = super.getView(position, convertView, parent)
                (view as? TextView)?.textSize = 14f
                return view
            }

            override fun getDropDownView(position: Int, convertView: View?, parent: ViewGroup): View {
                val view = super.getDropDownView(position, convertView, parent)
                (view as? TextView)?.textSize = 14f
                return view
            }
        }.apply {
            setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item)
        }
    }

    private fun loadClientCompanies(
        rawUrl: String,
        spinner: Spinner,
        clientList: ArrayList<Company>,
        companyNames: ArrayList<String>
    ) {
        val url = Constants.normalizeBaseUrl(rawUrl)
        if (url.isEmpty()) {
            Common.showToast(this, "Base URL cannot be empty", Common.ToastType.WARNING)
            return
        }
        if (!isNetworkAvailable()) {
            KioskDialogs.show(this, "Connection error", "Unable to connect. Please try again.", "Try Again", { loadClientCompanies(rawUrl, spinner, clientList, companyNames) }, "Back", null)
            return
        }

        val pDialog = AwesomeProgressDialog(this).apply {
            setCancelable(false); setTitle("Loading companies"); setMessage(""); setColoredCircle(R.color.pherosi); show()
        }
        AndroidNetworking.initialize(applicationContext, SslUtils.trustAllClient())
        AndroidNetworking.get("$url/api/admin/clients/all")
            .setTag("getClientCompanies")
            .setPriority(Priority.HIGH)
            .addHeaders("ngrok-skip-browser-warning", "true")
            .addHeaders("Accept", "application/json")
            .build()
            .getAsJSONObject(object : JSONObjectRequestListener {
                override fun onResponse(response: JSONObject) {
                    pDialog.hide()
                    clientList.clear()
                    companyNames.clear()

                    val dataArray = response.optJSONArray("data")
                    if (dataArray != null) {
                        for (i in 0 until dataArray.length()) {
                            val obj = dataArray.optJSONObject(i) ?: continue
                            val client = Company()
                            client.id = obj.optString("id", "")
                            val code = obj.optString("code", "")
                            val name = obj.optString("name", "")
                            client.name = if (code.isNotBlank()) "$code - $name" else name
                            if (client.id.isNotBlank() && client.name.isNotBlank()) {
                                clientList.add(client)
                                companyNames.add(client.name)
                            }
                        }
                    }

                    if (clientList.isEmpty()) {
                        companyNames.add("No companies found")
                        Common.showToast(this@SelectOptionActivity, "No companies found", Common.ToastType.ERROR)
                    }

                    spinner.adapter = makeCompanyAdapter(companyNames)
                    val savedIndex = clientList.indexOfFirst { it.id.toIntOrNull() == Constants.clientId }
                    if (savedIndex >= 0) {
                        spinner.setSelection(savedIndex)
                    }
                }

                override fun onError(anError: ANError) {
                    pDialog.hide()
                    clientList.clear()
                    companyNames.clear()
                    companyNames.add("Unable to load companies")
                    spinner.adapter = makeCompanyAdapter(companyNames)
                    KioskDialogs.network(this@SelectOptionActivity, anError, "Unable to load companies. Please try again.", { loadClientCompanies(rawUrl, spinner, clientList, companyNames) })
                }
            })
    }


    override fun onClick(view: View?) {
        when (view?.id) {
            R.id.rlMalaysianPr -> {
                StaticData.isForeigner = false
                StaticData.collectCard = false
                StaticData.invitation = true
                StaticData.isVvip = false
                StaticData.base64_face = ""
                if (StaticData.moduleConfig.vpOCR) {
                    startActivity(Intent(this, PortraitCaptureActivity::class.java))
                } else {
                    startActivity(Intent(this, WelcomeActivity::class.java))
                }
            }
            R.id.rlForeigner -> {
                StaticData.isForeigner = true
                StaticData.invitation = false
                StaticData.collectCard = false
                StaticData.isVvip = false
                StaticData.base64_face = ""
                startActivity(Intent(this, WelcomeActivity::class.java))
            }
            R.id.rlCollect -> {
                StaticData.collectCard = true
                StaticData.invitation = false
                StaticData.isForeigner = false
                StaticData.isVvip = false
                StaticData.base64_face = ""
                startActivity(Intent(this, VvipQrScanActivity::class.java))
            }
        }
    }

    private fun requestPermissions(showToast: Boolean) {
        if (checkSelfPermission("android.permission.CAMERA") == PackageManager.PERMISSION_GRANTED) {
            invokeConfigApi()
            return
        }
        if (showToast) {
            Common.showToast(this, "Please allow permissions to continue.", Common.ToastType.WARNING)
        }
        requestPermissions(arrayOf("android.permission.CAMERA"), PERMISSIONS_REQUEST)
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode != PERMISSIONS_REQUEST) return
        if (grantResults.isNotEmpty() && grantResults[0] == PackageManager.PERMISSION_GRANTED) {
            invokeConfigApi()
        } else {
            KioskDialogs.show(this, "Camera access", "Camera access is required to continue.",
                "Allow Camera", {
                    startActivity(Intent(android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS,
                        android.net.Uri.parse("package:$packageName")))
                }, "Back", { finish() })
        }
    }

    override fun onBackPressed() {
        val dialog = AwesomeInfoDialog(this)
        dialog.setTitle("Confirmation")
        dialog.setMessage("Do you really want to close the ${getString(R.string.app_name)}?")
        dialog.setColoredCircle(com.awesomedialog.blennersilva.awesomedialoglibrary.R.color.dialogInfoBackgroundColor)
        dialog.setDialogIconAndColor(com.awesomedialog.blennersilva.awesomedialoglibrary.R.drawable.ic_dialog_info, com.awesomedialog.blennersilva.awesomedialoglibrary.R.color.white)
        dialog.setCancelable(false)
        dialog.setPositiveButtonText("Yes")
        dialog.setPositiveButtonbackgroundColor(com.awesomedialog.blennersilva.awesomedialoglibrary.R.color.dialogInfoBackgroundColor)
        dialog.setPositiveButtonTextColor(com.awesomedialog.blennersilva.awesomedialoglibrary.R.color.white)
        dialog.setPositiveButtonClick(object : Closure {
            override fun exec() { dialog.hide(); finish() }
        })
        dialog.setNegativeButtonText("No")
        dialog.setNegativeButtonbackgroundColor(com.awesomedialog.blennersilva.awesomedialoglibrary.R.color.dialogInfoBackgroundColor)
        dialog.setNegativeButtonTextColor(com.awesomedialog.blennersilva.awesomedialoglibrary.R.color.white)
        dialog.setNegativeButtonClick(object : Closure {
            override fun exec() { dialog.hide() }
        })
        dialog.show()
    }

    override fun onStart() {
        super.onStart()
        StaticData.request = DoVisitorPassReqMobile()
        applyFeatureFlags()
    }
    override fun onResume() {
        super.onResume()
        invokeConfigApi()
        configRefreshHandler.postDelayed(configRefreshRunnable, 30000)
    }
    override fun onPause() {
        super.onPause()
        configRefreshHandler.removeCallbacks(configRefreshRunnable)
    }
}
