// Cars, vanilla boats and motorbikes share only Transport, which 4_World cannot mod,
// so each class forwards the same hooks. Expansion boats and helicopters are CarScript.
class SentinelVehicleHooks
{
    static void OnEngine(Transport vehicle, string eventType)
    {
        if (GetGame().IsServer())
        {
            SentinelEventStore.RecordVehicleActivity(vehicle, eventType, PlayerBase.Cast(vehicle.CrewMember(0)));
        }
    }

    static void OnHit(Transport vehicle, TotalDamageResult damageResult, EntityAI source, string ammo)
    {
        if (!GetGame().IsServer())
        {
            return;
        }
        if (SentinelAssetIndex.Enabled())
        {
            SentinelDamageAggregator.OnHit(vehicle, SentinelAssetIndex.VehicleRecordOf(vehicle), damageResult, source, ammo);
            return;
        }
        SentinelEventStore.RecordVehicleActivity(vehicle, "vehicle_damaged", PlayerBase.Cast(source));
    }
}

modded class CarScript
{
    override void OnEngineStart()
    {
        super.OnEngineStart();
        SentinelVehicleHooks.OnEngine(this, "vehicle_engine_started");
    }

    override void OnEngineStop()
    {
        super.OnEngineStop();
        SentinelVehicleHooks.OnEngine(this, "vehicle_engine_stopped");
    }

    override void EEHitBy(TotalDamageResult damageResult, int damageType, EntityAI source, int component, string dmgZone, string ammo, vector modelPos, float speedCoef)
    {
        super.EEHitBy(damageResult, damageType, source, component, dmgZone, ammo, modelPos, speedCoef);
        SentinelVehicleHooks.OnHit(this, damageResult, source, ammo);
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

modded class BoatScript
{
    override void OnEngineStart()
    {
        super.OnEngineStart();
        SentinelVehicleHooks.OnEngine(this, "vehicle_engine_started");
    }

    override void OnEngineStop()
    {
        super.OnEngineStop();
        SentinelVehicleHooks.OnEngine(this, "vehicle_engine_stopped");
    }

    override void EEHitBy(TotalDamageResult damageResult, int damageType, EntityAI source, int component, string dmgZone, string ammo, vector modelPos, float speedCoef)
    {
        super.EEHitBy(damageResult, damageType, source, component, dmgZone, ammo, modelPos, speedCoef);
        SentinelVehicleHooks.OnHit(this, damageResult, source, ammo);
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

modded class MotorbikeScript
{
    override void OnEngineStart()
    {
        super.OnEngineStart();
        SentinelVehicleHooks.OnEngine(this, "vehicle_engine_started");
    }

    override void OnEngineStop()
    {
        super.OnEngineStop();
        SentinelVehicleHooks.OnEngine(this, "vehicle_engine_stopped");
    }

    override void EEHitBy(TotalDamageResult damageResult, int damageType, EntityAI source, int component, string dmgZone, string ammo, vector modelPos, float speedCoef)
    {
        super.EEHitBy(damageResult, damageType, source, component, dmgZone, ammo, modelPos, speedCoef);
        SentinelVehicleHooks.OnHit(this, damageResult, source, ammo);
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
