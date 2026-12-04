package com.safeg.activities

import android.content.Intent
import android.os.Bundle
import android.view.View
import androidx.appcompat.app.AppCompatActivity
import com.safeg.databinding.ActivityKioskDeviceApprovalBinding
import com.safeg.utils.KioskDeviceApprovalManager

class KioskDeviceApprovalActivity : AppCompatActivity() {
    private lateinit var binding: ActivityKioskDeviceApprovalBinding
    private lateinit var approvalManager: KioskDeviceApprovalManager

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityKioskDeviceApprovalBinding.inflate(layoutInflater)
        setContentView(binding.root)

        approvalManager = KioskDeviceApprovalManager(this)
        binding.textDeviceInfo.text = approvalManager.deviceDisplayInfo()
        binding.buttonCheckAgain.setOnClickListener { checkDevice() }

        checkDevice()
    }

    private fun checkDevice() {
        setLoading(true)

        Thread {
            runCatching {
                approvalManager.registerOrCheckDevice()
            }.onSuccess { approved ->
                runOnUiThread {
                    if (approved) {
                        openKioskSetup()
                    } else {
                        showPending()
                    }
                }
            }.onFailure { error ->
                runOnUiThread {
                    setLoading(false)
                    binding.textTitle.text = "Unable to Check Device"
                    android.util.Log.w("DeviceApproval", "Unable to check device", error)
                    binding.textMessage.text = "Unable to verify this kiosk. Please check the connection and try again."
                    binding.buttonCheckAgain.visibility = View.VISIBLE
                }
            }
        }.start()
    }

    private fun setLoading(isLoading: Boolean) {
        binding.buttonCheckAgain.isEnabled = !isLoading
        binding.buttonCheckAgain.text = if (isLoading) "Checking..." else "Check Again"
        if (isLoading) {
            binding.textTitle.text = "Checking Device"
            binding.textMessage.text = "Please wait while this kiosk is verified."
        }
    }

    private fun showPending() {
        setLoading(false)
        binding.textTitle.text = "Device Pending Approval"
        binding.textMessage.text = "This device has been registered. Ask admin to approve this device, then tap Check Again."
        binding.buttonCheckAgain.visibility = View.VISIBLE
    }

    private fun openKioskSetup() {
        startActivity(Intent(this, SelectOptionActivity::class.java))
        finish()
    }
}
