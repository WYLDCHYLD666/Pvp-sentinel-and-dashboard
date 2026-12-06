modded class CarScript
{
    override void OnEngineStart()
    {
        super.OnEngineStart();
        if (GetGame().IsServer())
        {
            SentinelEventStore.RecordVehicleActivity(this, "vehicle_engine_started", PlayerBase.Cast(CrewMember(0)));
        }
    }

    override void OnEngineStop()
    {
        super.OnEngineStop();
        if (GetGame().IsServer())
        {
            SentinelEventStore.RecordVehicleActivity(this, "vehicle_engine_stopped", PlayerBase.Cast(CrewMember(0)));
        }
    }

    override void EEHitBy(TotalDamageResult damageResult, int damageType, EntityAI source, int component, string dmgZone, string ammo, vector modelPos, float speedCoef)
    {
        super.EEHitBy(damageResult, damageType, source, component, dmgZone, ammo, modelPos, speedCoef);
        if (!GetGame().IsServer())
        {
            return;
        }
        if (SentinelAssetIndex.Enabled())
        {
            SentinelDamageAggregator.OnHit(this, SentinelAssetIndex.VehicleRecordOf(this), damageResult, source, ammo);
            return;
        }
        SentinelEventStore.RecordVehicleActivity(this, "vehicle_damaged", PlayerBase.Cast(source));
    }

    override void EEInit()
    {
        super.EEInit();
        SentinelAssetIndex.OnVehicleInit(this);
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
