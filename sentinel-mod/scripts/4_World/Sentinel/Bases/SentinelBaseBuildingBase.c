modded class BaseBuildingBase
{
    override void EEHitBy(TotalDamageResult damageResult, int damageType, EntityAI source, int component, string dmgZone, string ammo, vector modelPos, float speedCoef)
    {
        super.EEHitBy(damageResult, damageType, source, component, dmgZone, ammo, modelPos, speedCoef);
        if (GetGame().IsServer())
        {
            SentinelEventStore.RecordBaseActivity(this, "base_damage", PlayerBase.Cast(source));
        }
    }

    override void EEInit()
    {
        super.EEInit();
        SentinelAssetIndex.OnBaseInit(this);
    }

    override void EEKilled(Object killer)
    {
        super.EEKilled(killer);
        SentinelAssetIndex.OnKilled(this);
    }

    override void EEDelete(EntityAI parent)
    {
        SentinelAssetIndex.OnDeleted(this);
        super.EEDelete(parent);
    }
}
