class SentinelAssetRegistryEntry
{
    string asset_id;
    string asset_kind;
    string class_name;
    float x;
    float y;
    float z;
    string first_seen_at;
    string last_seen_at;
}

class SentinelAssetRegistryData
{
    ref array<ref SentinelAssetRegistryEntry> entries = new array<ref SentinelAssetRegistryEntry>();
}

class SentinelAssetRegistry
{
    private static ref SentinelAssetRegistryData s_Data;
    private static bool s_Dirty;
    private static int s_NextId = 1;

    static void Init()
    {
        if (s_Data)
        {
            return;
        }

        s_Data = new SentinelAssetRegistryData();
        string error;
        if (FileExist(SentinelConstants.ASSET_REGISTRY_FILE) && !SentinelJsonFileLoader<SentinelAssetRegistryData>.LoadFile(SentinelConstants.ASSET_REGISTRY_FILE, s_Data, error))
        {
            Print(SentinelConstants.LOG_PREFIX + " asset registry load failed: " + error);
            s_Data = new SentinelAssetRegistryData();
        }

        if (!s_Data.entries)
        {
            s_Data.entries = new array<ref SentinelAssetRegistryEntry>();
        }
    }

    static string Resolve(string assetKind, string className, vector position, float matchRadius)
    {
        Init();

        SentinelAssetRegistryEntry match;
        int matchCount = 0;
        foreach (SentinelAssetRegistryEntry entry : s_Data.entries)
        {
            if (!entry || entry.asset_kind != assetKind || entry.class_name != className)
            {
                continue;
            }

            vector knownPosition = Vector(entry.x, entry.y, entry.z);
            if (vector.Distance(knownPosition, position) <= matchRadius)
            {
                match = entry;
                matchCount++;
            }
        }

        if (matchCount != 1)
        {
            match = new SentinelAssetRegistryEntry();
            match.asset_id = BuildId(assetKind);
            match.asset_kind = assetKind;
            match.class_name = className;
            match.first_seen_at = BuildUtcTimestamp();
            s_Data.entries.Insert(match);
        }

        match.x = position[0];
        match.y = position[1];
        match.z = position[2];
        match.last_seen_at = BuildUtcTimestamp();
        s_Dirty = true;
        return match.asset_id;
    }

    static void Flush()
    {
        if (!s_Data || !s_Dirty)
        {
            return;
        }

        string error;
        if (!SentinelJsonFileLoader<SentinelAssetRegistryData>.SaveFile(SentinelConstants.ASSET_REGISTRY_FILE, s_Data, error))
        {
            Print(SentinelConstants.LOG_PREFIX + " asset registry save failed: " + error);
            return;
        }

        s_Dirty = false;
    }

    private static string BuildId(string assetKind)
    {
        string id = "sentinel:" + assetKind + ":" + BuildUtcTimestamp() + ":" + GetGame().GetTime().ToString() + ":" + s_NextId.ToString();
        s_NextId++;
        return id;
    }

    private static string BuildUtcTimestamp()
    {
        int year;
        int month;
        int day;
        int hour;
        int minute;
        int second;
        GetYearMonthDayUTC(year, month, day);
        GetHourMinuteSecondUTC(hour, minute, second);
        return year.ToString() + "-" + Pad2(month) + "-" + Pad2(day) + "T" + Pad2(hour) + ":" + Pad2(minute) + ":" + Pad2(second) + "Z";
    }

    private static string Pad2(int value)
    {
        if (value < 10)
        {
            return "0" + value.ToString();
        }
        return value.ToString();
    }
}
