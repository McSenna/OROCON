package expo.modules.oroconnectkyc;

/** Temporal interaction detector, NOT PAD/identity proof. Inputs come only from
 * ML Kit on native camera frames. Provisional UX thresholds need device testing.
 * Never returns a biometric score or modifies the server approval state.
 */
public final class GestureSequence {
    public enum Step { POSITION, LEFT, CENTER_AFTER_LEFT, RIGHT, CENTER_FOR_BLINK, CLOSE_EYES, OPEN_EYES, COMPLETE }
    private Step step = Step.POSITION;
    private final long deadline;
    private long last = -1, stableSince = -1, closedAt = -1;
    private int frames = 0, tracked = -1;
    private boolean terminal = false;
    public GestureSequence(long started, long budgetMillis) {
        if (started < 0 || budgetMillis < 1000 || budgetMillis > 45000) throw new IllegalArgumentException("GESTURE_BUDGET");
        deadline = started + budgetMillis;
    }
    public Step step() { return step; }
    public boolean complete() { return step == Step.COMPLETE && !terminal; }
    public void cancel() { terminal = true; }
    private void unstable() { stableSince = -1; frames = 0; }
    private void reset() { step = Step.POSITION; tracked = -1; closedAt = -1; unstable(); }
    private boolean stable(long now, int minimumFrames, long minimumMillis) {
        if (stableSince < 0) stableSince = now;
        frames++;
        return frames >= minimumFrames && now - stableSince >= minimumMillis;
    }
    private static boolean finite(double v) { return !Double.isNaN(v) && !Double.isInfinite(v); }
    private static boolean probability(Double v) { return v != null && finite(v) && v >= 0 && v <= 1; }

    public String observe(long now, int count, int trackingId, double cx, double cy, double width, double height,
                          double yaw, double pitch, double roll, Double leftOpen, Double rightOpen) {
        if (terminal || now >= deadline) { terminal = true; return "expired_or_cancelled"; }
        if (now < 0 || now <= last) { unstable(); return "fresh_frame_required"; }
        long gap = last < 0 ? 0 : now - last;
        last = now;
        if (gap > 1200) reset();
        else if (gap > 350) { unstable(); if (step == Step.OPEN_EYES) { step = Step.CLOSE_EYES; closedAt = -1; } }
        if (count != 1 || trackingId < 0) { reset(); return count > 1 ? "one_face_only" : "face_required"; }
        if (tracked != -1 && trackingId != tracked) reset();
        tracked = trackingId;
        if (!finite(cx) || !finite(cy) || !finite(width) || !finite(height) || !finite(yaw) || !finite(pitch) || !finite(roll)
            || cx < .25 || cx > .75 || cy < .22 || cy > .78 || width < .18 || width > .80 || height < .18 || height > .90
            || Math.abs(pitch) > 20 || Math.abs(roll) > 18 || Math.abs(yaw) > 60) {
            unstable(); if (step == Step.OPEN_EYES) { step = Step.CLOSE_EYES; closedAt = -1; }
            return "position_face";
        }
        boolean frontal = Math.abs(yaw) <= 12;
        boolean eyesKnown = probability(leftOpen) && probability(rightOpen);
        boolean open = eyesKnown && leftOpen >= .70 && rightOpen >= .70;
        boolean closed = eyesKnown && leftOpen <= .25 && rightOpen <= .25;
        boolean matches;
        switch (step) {
            case POSITION: matches = frontal; break;
            // ML Kit Euler Y is defined relative to the CAMERA. The front preview
            // is mirrored: applicant's own LEFT corresponds to positive camera yaw.
            // Physical left/right mapping is a required device acceptance case.
            case LEFT: matches = yaw >= 25 && yaw <= 55; break;
            case RIGHT: matches = yaw <= -25 && yaw >= -55; break;
            case CENTER_AFTER_LEFT: matches = frontal; break;
            case CENTER_FOR_BLINK: matches = frontal && open; break;
            case CLOSE_EYES: matches = frontal && closed; break;
            case OPEN_EYES:
                if (closedAt < 0 || now - closedAt > 900 || !frontal || !eyesKnown) {
                    step = Step.CENTER_FOR_BLINK; closedAt = -1; unstable(); return "blink_again";
                }
                matches = open; break;
            case COMPLETE: return "complete_local_interaction_not_liveness";
            default: return "position_face";
        }
        if (!matches) { unstable(); return "follow_prompt"; }
        boolean blinkStep = step == Step.CLOSE_EYES || step == Step.OPEN_EYES;
        if (stable(now, blinkStep ? 2 : 3, blinkStep ? 60 : 120)) {
            if (step == Step.CLOSE_EYES) closedAt = now;
            step = Step.values()[step.ordinal() + 1]; unstable();
        }
        return complete() ? "complete_local_interaction_not_liveness" : "follow_prompt";
    }
}
