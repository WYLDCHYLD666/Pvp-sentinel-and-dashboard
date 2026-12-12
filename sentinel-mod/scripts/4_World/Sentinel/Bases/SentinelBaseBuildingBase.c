modded class BaseBuildingBase
{
    override void EEHitBy(TotalDamageResult damageResult, int damageType, EntityAI source, int component, string dmgZone, string ammo, vector modelPos, float speedCoef)
    {
        super.EEHitBy(damageResult, damageType, source, component, dmgZone, ammo, modelPos, speedCoef);
        if (!GetGame().IsServer())
        {
            return;
        }
        if (SentinelAssetIndex.Enabled())
        {
            SentinelDamageAggregator.OnHit(this, SentinelAssetIndex.BaseRecordOf(this), damageResult, source, ammo);
            PlayerBase attacker = SentinelDamageAggregator.AttackerOf(source);
            if (attacker && attacker.GetIdentity())
            {
                SentinelPartHits.Remember(GetID(), dmgZone, attacker.GetIdentity().GetId(), attacker.GetIdentity().GetName(), ammo, GetGame().GetTime());
            }
            return;
        }
        SentinelEventStore.RecordBaseActivity(this, "base_damage", PlayerBase.Cast(source));
    }

    override void OnPartDestroyedServer(Man player, string part_name, int action_id, bool destroyed_by_connected_part = false)
    {
        super.OnPartDestroyedServer(player, part_name, action_id, destroyed_by_connected_part);
        if (GetGame().IsServer())
        {
            SentinelPartHits.OnPartDestroyed(this, player, part_name, destroyed_by_connected_part);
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
