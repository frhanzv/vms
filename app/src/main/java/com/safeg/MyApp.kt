package com.safeg

import android.app.Application
import android.content.Context
import android.text.TextUtils
import com.androidnetworking.AndroidNetworking
import com.safeg.offline.OfflineSyncWorker


class MyApp : Application() {

    override fun onCreate() {
        super.onCreate()
        instance = this
        registerActivityLifecycleCallbacks(object : ActivityLifecycleCallbacks {
            override fun onActivityResumed(activity: android.app.Activity) { com.safeg.utils.KioskDialogs.resumed(activity) }
            override fun onActivityPaused(activity: android.app.Activity) { com.safeg.utils.KioskDialogs.paused(activity) }
            override fun onActivityDestroyed(activity: android.app.Activity) { com.safeg.utils.KioskDialogs.paused(activity) }
            override fun onActivityCreated(activity: android.app.Activity, state: android.os.Bundle?) {}
            override fun onActivityStarted(activity: android.app.Activity) {}
            override fun onActivityStopped(activity: android.app.Activity) {}
            override fun onActivitySaveInstanceState(activity: android.app.Activity, state: android.os.Bundle) {}
        })


        AndroidNetworking.initialize(context);
        OfflineSyncWorker.schedule(this)

    }


    companion object {
        // TAG variable stores to application class name, when data is downloading,
        // then each request is has this same tag so that if user cancel download,
        // we can cancel all the pending request with this tag.
        val TAG = MyApp::class.java.simpleName

        /**
         * Singleton pattern is used in this class.
         *
         * @return MyApp Instance
         */
        // private instance for App
        @get:Synchronized
        var instance: MyApp? = null
            private set

        // image loader for showing images in grid view when show images are "yes"
        //private ImageLoader mImageLoader;
        val context: Context?
            get() = instance
    }
}
