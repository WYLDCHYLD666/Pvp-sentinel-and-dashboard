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
}
