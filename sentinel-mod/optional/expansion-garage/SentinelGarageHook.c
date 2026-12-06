#ifdef EXPANSIONMODGARAGE
// A vehicle the garage deletes after storing is "stored", not "removed".
modded class ExpansionGarageModule
{
    override protected bool StoreVehicle(ExpansionGarageVehicleData vehicleData, EntityAI vehicleEntity)
    {
        SentinelAssetIndex.MarkPendingStore(vehicleEntity);
        bool stored = super.StoreVehicle(vehicleData, vehicleEntity);
        if (!stored)
        {
            SentinelAssetIndex.ClearPendingStore(vehicleEntity);
        }
        return stored;
    }
}
#endif
