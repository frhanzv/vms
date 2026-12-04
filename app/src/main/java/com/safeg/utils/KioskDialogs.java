package com.safeg.utils;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Context;
import android.content.ContextWrapper;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.os.Handler;
import android.os.Looper;
import android.util.Log;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.Window;
import android.view.WindowManager;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import com.androidnetworking.error.ANError;
import java.lang.ref.WeakReference;
import java.util.ArrayDeque;
import java.util.WeakHashMap;

/** One consistent, lifecycle-owned error surface. Never retries a write automatically. */
public final class KioskDialogs {
    private static final Handler MAIN = new Handler(Looper.getMainLooper());
    private static final WeakHashMap<Activity, State> STATES = new WeakHashMap<>();
    private static WeakReference<Activity> foreground = new WeakReference<>(null);
    private static final int ORANGE = Color.rgb(255, 75, 24);
    private static class State { AlertDialog dialog; String message; ArrayDeque<Runnable> pending = new ArrayDeque<>(); }
    private KioskDialogs() {}

    public static void resumed(Activity activity) { foreground = new WeakReference<>(activity); }
    public static void paused(Activity activity) {
        if (foreground.get() == activity) foreground.clear();
        State state = STATES.remove(activity);
        if (state != null) { state.pending.clear(); if (state.dialog != null) { state.dialog.setOnDismissListener(null); state.dialog.dismiss(); } }
    }
    public static boolean isShowing(Activity activity) {
        State state = STATES.get(activity);
        return state != null && state.dialog != null && state.dialog.isShowing();
    }
    private static Activity owner(Context context) {
        while (context instanceof ContextWrapper) {
            if (context instanceof Activity) return (Activity) context;
            Context next = ((ContextWrapper) context).getBaseContext();
            if (next == context) break;
            context = next;
        }
        return foreground.get();
    }
    public static void error(Context context, String raw) {
        Log.w("KioskError", String.valueOf(raw));
        show(context, "Unable to continue", KioskErrorMessages.friendly(raw), "OK", null, null, null);
    }
    public static void network(Activity activity, ANError error, String fallback, Runnable retry) {
        if (error != null) Log.e("KioskApiError", "code=" + error.getErrorCode() + " detail=" + error.getErrorDetail());
        String message = KioskErrorMessages.network(error == null ? 0 : error.getErrorCode(), fallback);
        show(activity, "Unable to continue", message, retry == null ? "OK" : "Try Again", retry,
                retry == null ? null : "Back", retry == null ? null : activity::finish);
    }
    /** Only pass developer-authored text here, never API/SDK response text. */
    public static void show(Context context, String title, String message, String positive, Runnable action,
                            String negative, Runnable back) {
        Activity activity = owner(context);
        if (activity == null) { Log.w("KioskError", "No active screen for error"); return; }
        MAIN.post(() -> {
            if (activity.isFinishing() || activity.isDestroyed() || foreground.get() != activity) return;
            State state = STATES.get(activity);
            if (state == null) { state = new State(); STATES.put(activity, state); }
            if (state.dialog != null) {
                if (!message.equals(state.message)) state.pending.add(() -> show(activity,title,message,positive,action,negative,back));
                return;
            }
            final State current = state;
            LinearLayout panel = new LinearLayout(activity);
            panel.setOrientation(LinearLayout.VERTICAL);
            panel.setPadding(dp(activity,24),dp(activity,24),dp(activity,24),dp(activity,24));
            GradientDrawable surface = new GradientDrawable(); surface.setColor(Color.WHITE); surface.setCornerRadius(dp(activity,20)); panel.setBackground(surface);
            TextView icon = label(activity, "!", 28, ORANGE);
            icon.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
            icon.setImportantForAccessibility(android.view.View.IMPORTANT_FOR_ACCESSIBILITY_NO);
            GradientDrawable iconBackground = new GradientDrawable();
            iconBackground.setColor(Color.rgb(255,240,233)); iconBackground.setShape(GradientDrawable.OVAL); icon.setBackground(iconBackground);
            LinearLayout.LayoutParams iconParams = new LinearLayout.LayoutParams(dp(activity,56),dp(activity,56));
            iconParams.gravity=Gravity.CENTER_HORIZONTAL; iconParams.bottomMargin=dp(activity,20); panel.addView(icon,iconParams);
            TextView heading = label(activity,title,24,Color.rgb(16,27,50)); heading.setTypeface(Typeface.DEFAULT,Typeface.BOLD);
            panel.addView(heading);
            TextView body = label(activity,message,20,Color.rgb(55,65,81));
            LinearLayout.LayoutParams messageParams = new LinearLayout.LayoutParams(-1,-2); messageParams.topMargin=dp(activity,12); panel.addView(body,messageParams);
            LinearLayout buttons = new LinearLayout(activity);
            boolean stacked = activity.getResources().getConfiguration().fontScale > 1.3f;
            buttons.setOrientation(stacked ? LinearLayout.VERTICAL : LinearLayout.HORIZONTAL);
            LinearLayout.LayoutParams actionsParams=new LinearLayout.LayoutParams(-1,-2); actionsParams.topMargin=dp(activity,24);panel.addView(buttons,actionsParams);
            AlertDialog dialog = new AlertDialog.Builder(activity).create();
            current.dialog=dialog; current.message=message;
            if (negative != null) addButton(activity,buttons,negative,false,stacked,() -> { current.pending.clear(); dialog.dismiss(); if(back!=null)back.run(); });
            addButton(activity,buttons,positive,true,stacked,() -> { dialog.dismiss(); if(action!=null)action.run(); });
            ScrollView scroll = new ScrollView(activity); scroll.setFillViewport(false);scroll.addView(panel);
            dialog.setView(scroll,0,0,0,0);dialog.setCancelable(false);
            dialog.setOnDismissListener(d -> {
                current.dialog=null;current.message=null;
                if (!current.pending.isEmpty()) MAIN.post(current.pending.remove());
            });
            dialog.show();
            Window window=dialog.getWindow();
            if(window!=null){
                window.setBackgroundDrawableResource(android.R.color.transparent);
                window.addFlags(WindowManager.LayoutParams.FLAG_DIM_BEHIND);
                WindowManager.LayoutParams params=window.getAttributes();params.dimAmount=0.45f;window.setAttributes(params);
                int width=Math.min(dp(activity,560),(int)(activity.getResources().getDisplayMetrics().widthPixels*0.9f));
                window.setLayout(width,WindowManager.LayoutParams.WRAP_CONTENT);
                scroll.post(() -> { int max=(int)(activity.getResources().getDisplayMetrics().heightPixels*0.8f); if(scroll.getHeight()>max)window.setLayout(width,max); });
            }
        });
    }
    private static TextView label(Activity activity,String text,int sp,int color){ TextView view=new TextView(activity);view.setText(text);view.setTextSize(TypedValue.COMPLEX_UNIT_SP,sp);view.setTextColor(color);view.setGravity(Gravity.CENTER);view.setLineSpacing(0,1.2f);return view; }
    private static void addButton(Activity a,LinearLayout row,String text,boolean primary,boolean stacked,Runnable click){
        Button button=new Button(a);button.setText(text);button.setAllCaps(false);button.setTextSize(TypedValue.COMPLEX_UNIT_SP,20);button.setTextColor(primary?Color.WHITE:Color.rgb(55,65,81));button.setMinHeight(dp(a,56));button.setMinimumWidth(0);button.setPadding(dp(a,12),dp(a,10),dp(a,12),dp(a,10));
        GradientDrawable bg=new GradientDrawable();bg.setColor(primary?ORANGE:Color.WHITE);bg.setCornerRadius(dp(a,12));if(!primary)bg.setStroke(dp(a,1),Color.rgb(209,213,219));button.setBackground(bg);
        LinearLayout.LayoutParams p=new LinearLayout.LayoutParams(stacked?-1:0,-2,stacked?0:1); if(row.getChildCount()>0){if(stacked)p.topMargin=dp(a,12);else p.setMarginStart(dp(a,12));}row.addView(button,p);button.setOnClickListener(v->click.run());
    }
    private static int dp(Context context,int value){return Math.round(value*context.getResources().getDisplayMetrics().density);}
}
