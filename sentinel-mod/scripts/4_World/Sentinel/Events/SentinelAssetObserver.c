// Lightweight native source for the base/vehicle intelligence event contract.
// It is deliberately observation-only: proximity never implies ownership.
class SentinelAssetObserver
{
    private static bool s_Started;

    static void Start()
    {
        if (s_Started || !GetGame() || !GetGame().IsServer())
        {
            return;
        }

        s_Started = true;
        SentinelAssetRegistry.Init();
        SentinelAssetIntelligenceConfig config = SentinelAssetIntelligenceSettings.Get();
        GetGame().GetCallQueue(CALL_CATEGORY_SYSTEM).CallLater(SentinelAssetObserver.ScanNearbyAssets, config.scan_interval_ms, true);
        Print(SentinelConstants.LOG_PREFIX + " asset observer started interval_ms=" + config.scan_interval_ms.ToString() + " radius_m=" + config.scan_radius_metres.ToString());
    }

    static void ScanNearbyAssets()
    {
        array<Man> players = new array<Man>();
        GetGame().GetPlayers(players);
        SentinelAssetIntelligenceConfig config = SentinelAssetIntelligenceSettings.Get();

        foreach (Man man : players)
        {
            PlayerBase observer = PlayerBase.Cast(man);
            if (!observer || !observer.GetIdentity())
            {
                continue;
            }

            array<Object> objects = new array<Object>();
            array<CargoBase> proxies = new array<CargoBase>();
            GetGame().GetObjectsAtPosition3D(observer.GetPosition(), config.scan_radius_metres, objects, proxies);

            array<Object> baseAssets = new array<Object>();
            foreach (Object object : objects)
            {
                if (!object)
                {
                    continue;
                }

                CarScript vehicle = CarScript.Cast(object);
                if (vehicle)
                {
                    string vehicleId = SentinelAssetRegistry.Resolve("vehicle", vehicle.GetType(), vehicle.GetPosition(), config.vehicle_id_match_radius_metres);
                    SentinelEventStore.RecordAssetObservedById(vehicleId, "vehicle", vehicle.GetType(), vehicle.GetPosition(), observer);
                    continue;
                }

                BaseBuildingBase baseAsset = BaseBuildingBase.Cast(object);
                if (baseAsset)
                {
                    baseAssets.Insert(baseAsset);
                }
            }

            RecordBaseClusters(baseAssets, observer, config);
        }

        SentinelAssetRegistry.Flush();
    }

    private static void RecordBaseClusters(array<Object> baseAssets, PlayerBase observer, SentinelAssetIntelligenceConfig config)
    {
        array<bool> consumed = new array<bool>();
        consumed.Resize(baseAssets.Count());

        for (int i = 0; i < baseAssets.Count(); i++)
        {
            if (consumed.Get(i) || !baseAssets.Get(i))
            {
                continue;
            }

            vector center = baseAssets.Get(i).GetPosition();
            int members = 0;
            for (int j = i; j < baseAssets.Count(); j++)
            {
                Object candidate = baseAssets.Get(j);
                if (!candidate || vector.Distance(center, candidate.GetPosition()) > config.base_cluster_radius_metres)
                {
                    continue;
                }

                consumed.Set(j, true);
                members++;
            }

            if (members == 0)
            {
                continue;
            }

            string baseId = SentinelAssetRegistry.Resolve("base", "base_cluster", center, config.base_id_match_radius_metres);
            SentinelEventStore.RecordAssetObservedById(baseId, "base", "base_cluster", center, observer);
        }
    }
}
