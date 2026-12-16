package expo.modules.oroconnectkyc;
public final class GestureSequenceTest {
    private static int checks=0; private static long t=0;
    private static void check(boolean value) { checks++; if(!value)throw new AssertionError("GESTURE_SYNTHETIC_CHECK_"+checks); }
    private static void frames(GestureSequence s,double yaw,Double l,Double r) {
        for(int n=0;n<4;n++){t+=70;s.observe(t,1,7,.5,.5,.4,.5,yaw,0,0,l,r);}
    }
    private static GestureSequence newSequence(){t=0;return new GestureSequence(0,45000);}
    private static void beforeBlink(GestureSequence s){frames(s,0,.9,.9);frames(s,30,.9,.9);frames(s,0,.9,.9);frames(s,-30,.9,.9);frames(s,0,.9,.9);}
    public static void main(String[] ignored) {
        GestureSequence s=newSequence();beforeBlink(s);check(s.step()==GestureSequence.Step.CLOSE_EYES);
        frames(s,0,.1,.1);check(s.step()==GestureSequence.Step.OPEN_EYES);frames(s,0,.9,.9);check(s.complete());
        s=newSequence();frames(s,-30,.9,.9);check(s.step()==GestureSequence.Step.POSITION);
        frames(s,0,.9,.9);frames(s,-30,.9,.9);check(s.step()==GestureSequence.Step.LEFT); // no out-of-order advance
        s=newSequence();beforeBlink(s);frames(s,0,.1,.9);check(!s.complete()&&s.step()==GestureSequence.Step.CLOSE_EYES);
        frames(s,0,null,null);check(!s.complete());
        s=newSequence();beforeBlink(s);frames(s,0,.1,.1);t+=1000;s.observe(t,1,7,.5,.5,.4,.5,0,0,0,.9,.9);check(!s.complete());
        s=newSequence();frames(s,0,.9,.9);frames(s,30,.9,.9);s.observe(t+70,2,7,.5,.5,.4,.5,0,0,0,.9,.9);check(s.step()==GestureSequence.Step.POSITION);
        s=newSequence();frames(s,0,.9,.9);s.observe(t+70,1,8,.5,.5,.4,.5,30,0,0,.9,.9);check(s.step()==GestureSequence.Step.POSITION);
        s=newSequence();frames(s,0,.9,.9);t+=1500;s.observe(t,1,7,.5,.5,.4,.5,30,0,0,.9,.9);check(s.step()==GestureSequence.Step.POSITION);
        s=newSequence();for(int i=0;i<20;i++)s.observe(1,1,7,.5,.5,.4,.5,0,0,0,.9,.9);check(s.step()==GestureSequence.Step.POSITION);
        s=newSequence();s.observe(45000,1,7,.5,.5,.4,.5,0,0,0,.9,.9);check(!s.complete());
        s=newSequence();s.cancel();beforeBlink(s);check(!s.complete());
        for(double value:new double[]{Double.NaN,Double.POSITIVE_INFINITY,-1000,1000}){
            s=newSequence();frames(s,value,.9,.9);check(s.step()==GestureSequence.Step.POSITION);
        }
        for(double value:new double[]{Double.NaN,-1,2}){
            s=newSequence();beforeBlink(s);frames(s,0,value,value);check(!s.complete());
        }
        s=newSequence();for(int i=0;i<10;i++){t+=70;s.observe(t,1,7,.01,.5,.4,.5,0,0,0,.9,.9);}check(s.step()==GestureSequence.Step.POSITION);
        System.out.println("{\"status\":\"PASS\",\"checks\":"+checks+",\"scope\":\"actual Java temporal detector; synthetic landmarks only; Android camera NOT TESTED\"}");
    }
}
