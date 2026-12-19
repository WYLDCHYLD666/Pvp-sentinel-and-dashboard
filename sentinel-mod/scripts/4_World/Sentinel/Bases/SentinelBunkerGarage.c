// Ghostz Mega Bunkers keeps a garage's code lock in an invisible but solid box in the middle
// of the car doorway, 1.5 m up, even with the doors open. Taller vehicles hit it.
class SentinelBunkerGarage
{
    // Must stay under 1.0: the bunker mod only finds its box within 1 m of the door point.
    static const float LOCK_BOX_RAISE = 0.9;

    static void Start()
    {
#ifdef GhostzBunkers
        GetGame().GetCallQueue(CALL_CATEGORY_SYSTEM).CallLater(SentinelBunkerGarage.RaiseLockBoxes, 10000, true);
        Print(SentinelConstants.LOG_PREFIX + " bunker garage lock box raise on");
#endif
    }

#ifdef GhostzBunkers
    // Repeats because new garages, and boxes the bunker mod makes again, start at the old height.
    static void RaiseLockBoxes()
    {
        foreach (GBK_Lockable lockable : GBK_Registry.s_Lockables)
        {
            GBK_Garage garage = GBK_Garage.Cast(lockable);
            if (!garage || garage.GBK_Kind() != 0)
            {
                continue;
            }

            EntityAI box = garage.GBK_LockBox();
            vector target = garage.GBK_RaidPoint() + Vector(0, LOCK_BOX_RAISE, 0);
            if (!box || vector.Distance(box.GetPosition(), target) < 0.05)
            {
                continue;
            }

            // The bunker mod's own helper moves the solid shape along with the object.
            GBK_Util.Place(box, target, garage.GBK_Yaw());
            Print(SentinelConstants.LOG_PREFIX + " bunker garage lock box raised at " + box.GetPosition().ToString());
        }
    }
#endif
}
