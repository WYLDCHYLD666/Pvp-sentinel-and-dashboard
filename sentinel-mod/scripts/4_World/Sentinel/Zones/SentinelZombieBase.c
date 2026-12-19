modded class ZombieBase
{
    // Weak pointers: the engine nulls one when its zombie is deleted, and the sweep drops it.
    protected static ref array<ZombieBase> s_SentinelZombies = new array<ZombieBase>();

    override void EEInit()
    {
        super.EEInit();

        if (GetGame().IsServer())
        {
            s_SentinelZombies.Insert(this);
        }
    }

    // Deletes living zombies inside trader zones. Bodies stay, so players can still loot them.
    static void SentinelSweepTraderZones()
    {
        SentinelPvPZoneManager zones = SentinelPvPZoneManager.GetInstance();
        int removed = 0;

        for (int i = s_SentinelZombies.Count() - 1; i >= 0; i--)
        {
            ZombieBase zombie = s_SentinelZombies[i];

            if (!zombie || !zombie.IsAlive())
            {
                s_SentinelZombies.Remove(i);
                continue;
            }

            // Expansion's zombie-type trader characters cannot be damaged: never remove those.
            if (zombie.GetAllowDamage() && zones.IsInTraderZone(zombie.GetPosition()))
            {
                s_SentinelZombies.Remove(i);
                GetGame().ObjectDelete(zombie);
                removed++;
            }
        }

        if (removed > 0)
        {
            Print(SentinelConstants.LOG_PREFIX + " removed " + removed.ToString() + " zombies from trader zones");
        }
    }
}
