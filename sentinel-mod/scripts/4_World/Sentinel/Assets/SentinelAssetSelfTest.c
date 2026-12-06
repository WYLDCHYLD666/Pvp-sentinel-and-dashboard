// Start-up self-test for the world-independent asset logic (Block 1).
// Runs only when asset_intelligence.json has "self_test_on_start": true and
// prints one PASS/FAIL line per case to the script log.
class SentinelAssetSelfTest
{
    private static int s_Failures;

    static int Run()
    {
        s_Failures = 0;
        Check("harness", true);
        return s_Failures;
    }

    static void Check(string name, bool ok)
    {
        if (ok)
        {
            Print(SentinelConstants.LOG_PREFIX + " SELFTEST PASS " + name);
            return;
        }

        s_Failures++;
        Print(SentinelConstants.LOG_PREFIX + " SELFTEST FAIL " + name);
    }
}
