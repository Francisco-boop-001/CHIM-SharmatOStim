Scriptname CHIM_SharmatOStimQuest extends Quest
{CHIM 4 Tier 2 ShARMAT/OStim lifecycle manager.
Tracks active OStim threads with fixed-size arrays (zero PapyrusUtil/StorageUtil dependency),
manages CHIM_API scene/mouth locks, emits plugin.sharmat-ostim.* context events, handles
rate-limited orgasm dialogue turns, tracks manual undress/redress clothing, and dispatches
player-confirmed scene launches.}

; --- Fixed-size thread tracking (8 threads x 5 actor slots = 40) ---
Bool[] _threadActive
Bool[] _threadStartEmitted
Int[] _threadIds
String[] _threadScenes
Float[] _threadLastChangeSent
Float[] _threadLastEndedAt
Actor[] _threadActors

; --- Fixed-size manual undress tracking (8 actors x 16 armor slots = 128) ---
Actor[] _undressActors
Armor[] _undressItems

; --- Orgasm turn cooldown tracking (8 actors) ---
Actor[] _orgasmActors
Float[] _orgasmLastTimes

; --- Fertility Mode Reloaded / FMR NG dedup & turn cooldown ---
Actor[] _fertCacheActors
Int[] _fertCacheBuckets
Actor[] _fertTurnActors
Float[] _fertTurnLastTimes

; --- Skooma physical SpeedMult boost tracking (8 actors) ---
Actor[] _skoomaSpeedActors
Float[] _skoomaSpeedDeltas

; --- v1.0.0 live excitement, hotkey consent, timed pulse & Sap collapse ---
Bool[] _threadHotkeyOriginated
Float[] _threadStartedAt
Actor[] _excActors
Float[] _excOrigMults
Actor[] _sapCollapsedActors

; --- v1.1.0 CBPC cooldown & DDI gag mouth-busy tracking ---
Actor[] _cbpcActors
Float[] _cbpcLastTimes
Actor[] _ddiGagActors

; --- Pending confirmation queue (4 slots) ---
Bool[] _confirmActive
String[] _confirmTokens
Actor[] _confirmActor1
Actor[] _confirmActor2
Actor[] _confirmActor3
String[] _confirmAct
String[] _confirmSceneTag
Int _confirmCounter = 0

Bool _initialized = false

; ============================================================
; INITIALIZATION & RESET
; ============================================================

Function EnsureArrays()
    If !_initialized
        _threadActive = new Bool[8]
        _threadStartEmitted = new Bool[8]
        _threadIds = new Int[8]
        _threadScenes = new String[8]
        _threadLastChangeSent = new Float[8]
        _threadActors = new Actor[40]

        _undressActors = new Actor[8]
        _undressItems = new Armor[128]

        _orgasmActors = new Actor[8]
        _orgasmLastTimes = new Float[8]

        _confirmActive = new Bool[4]
        _confirmTokens = new String[4]
        _confirmActor1 = new Actor[4]
        _confirmActor2 = new Actor[4]
        _confirmActor3 = new Actor[4]
        _confirmAct = new String[4]
        _confirmSceneTag = new String[4]

        Int i = 0
        While i < 8
            _threadActive[i] = False
            _threadStartEmitted[i] = False
            _threadIds[i] = -1
            _threadScenes[i] = ""
            _threadLastChangeSent[i] = 0.0
            _orgasmLastTimes[i] = 0.0
            i += 1
        EndWhile

        i = 0
        While i < 4
            _confirmActive[i] = False
            _confirmTokens[i] = ""
            _confirmAct[i] = ""
            _confirmSceneTag[i] = ""
            i += 1
        EndWhile

        _initialized = True
    EndIf

    ; Safe mid-save upgrade guard when loading a v0.1.0 save onto v0.1.1+.
    If _threadStartEmitted.Length != 8
        _threadStartEmitted = new Bool[8]
        Int k = 0
        While k < 8
            _threadStartEmitted[k] = False
            k += 1
        EndWhile
    EndIf

    ; Safe mid-save upgrade guard for v0.3.0 Fertility Mode arrays.
    If _fertCacheActors.Length != 16 || _fertCacheBuckets.Length != 16
        _fertCacheActors = new Actor[16]
        _fertCacheBuckets = new Int[16]
        Int fc = 0
        While fc < 16
            _fertCacheBuckets[fc] = -1
            fc += 1
        EndWhile
    EndIf

    If _fertTurnActors.Length != 8 || _fertTurnLastTimes.Length != 8
        _fertTurnActors = new Actor[8]
        _fertTurnLastTimes = new Float[8]
        Int ft = 0
        While ft < 8
            _fertTurnLastTimes[ft] = 0.0
            ft += 1
        EndWhile
    EndIf

    ; Safe mid-save upgrade guard for v0.6.0 Skooma SpeedMult tracking arrays.
    If _skoomaSpeedActors.Length != 8 || _skoomaSpeedDeltas.Length != 8
        _skoomaSpeedActors = new Actor[8]
        _skoomaSpeedDeltas = new Float[8]
        Int sk = 0
        While sk < 8
            _skoomaSpeedDeltas[sk] = 0.0
            sk += 1
        EndWhile
    EndIf

    ; Safe mid-save upgrade guard for v1.0.0 arrays.
    If _threadHotkeyOriginated.Length != 8
        _threadHotkeyOriginated = new Bool[8]
        Int hk = 0
        While hk < 8
            _threadHotkeyOriginated[hk] = False
            hk += 1
        EndWhile
    EndIf
    If _threadStartedAt.Length != 8
        _threadStartedAt = new Float[8]
        Int sa = 0
        While sa < 8
            _threadStartedAt[sa] = 0.0
            sa += 1
        EndWhile
    EndIf
    If _excActors.Length != 8 || _excOrigMults.Length != 8
        _excActors = new Actor[8]
        _excOrigMults = new Float[8]
        Int ex = 0
        While ex < 8
            _excOrigMults[ex] = 1.0
            ex += 1
        EndWhile
    EndIf
    If _sapCollapsedActors.Length != 8
        _sapCollapsedActors = new Actor[8]
    EndIf
    ; Safe mid-save upgrade guard for v1.0.4 scene_ended duplicate suppression.
    If _threadLastEndedAt.Length != 8
        _threadLastEndedAt = new Float[8]
        Int le = 0
        While le < 8
            _threadLastEndedAt[le] = 0.0
            le += 1
        EndWhile
    EndIf
    ; Safe mid-save upgrade guard for v1.1.0 CBPC & DDI arrays.
    If _cbpcActors.Length != 8 || _cbpcLastTimes.Length != 8
        _cbpcActors = new Actor[8]
        _cbpcLastTimes = new Float[8]
        Int cb = 0
        While cb < 8
            _cbpcLastTimes[cb] = 0.0
            cb += 1
        EndWhile
    EndIf
    If _ddiGagActors.Length != 8
        _ddiGagActors = new Actor[8]
    EndIf
EndFunction

Event OnInit()
    EnsureArrays()
    RegisterAllEvents()
    Debug.Trace("[CHIM-SharmatOStim] Quest OnInit complete.")
EndEvent

Function RegisterAllEvents()
    EnsureArrays()

    UnregisterForModEvent("ostim_start")
    UnregisterForModEvent("ostim_thread_start")
    UnregisterForModEvent("ostim_thread_scenechanged")
    UnregisterForModEvent("ostim_scenechanged")
    UnregisterForModEvent("ostim_actor_orgasm")
    UnregisterForModEvent("ostim_thread_end")
    UnregisterForModEvent("ostim_end")
    UnregisterForModEvent("CHIM_Confirmed")

    ; Fertility Mode Reloaded (current) + FMR NG event contract
    UnregisterForModEvent("FMR_ImmersiveEffectsUpdate")
    UnregisterForModEvent("FMR_ActorStatus")
    UnregisterForModEvent("FertilityModeConception")
    UnregisterForModEvent("FertilityModeImpregnate")
    UnregisterForModEvent("FertilityModeLabor")
    UnregisterForModEvent("FMPlusLabor")
    UnregisterForModEvent("FertilityModeAbort")
    UnregisterForModEvent("FMR_BabyStress")
    UnregisterForModEvent("FMR_BabyRelief")
    UnregisterForModEvent("FMR_BabyDamage")
    UnregisterForModEvent("FMR_BabyDeath")
    UnregisterForModEvent("FMR_BabyMiscarriage")
    UnregisterForModEvent("FMR_BabyStatus")
    UnregisterForModEvent("FMR_MotherDeath")
    UnregisterForModEvent("FMR_BabyTragedy")

    RegisterForModEvent("ostim_start", "OnOStimPlayerStart")
    RegisterForModEvent("ostim_thread_start", "OnOStimThreadStart")
    RegisterForModEvent("ostim_thread_scenechanged", "OnOStimThreadSceneChanged")
    RegisterForModEvent("ostim_scenechanged", "OnOStimPlayerSceneChanged")
    RegisterForModEvent("ostim_actor_orgasm", "OnOStimActorOrgasm")
    RegisterForModEvent("ostim_thread_end", "OnOStimThreadEnd")
    RegisterForModEvent("ostim_end", "OnOStimPlayerEnd")
    RegisterForModEvent("CHIM_Confirmed", "OnChimConfirmed")

    RegisterForModEvent("FMR_ImmersiveEffectsUpdate", "OnFmrImmersiveEffectsUpdate")
    RegisterForModEvent("FMR_ActorStatus", "OnFmrActorStatus")
    RegisterForModEvent("FertilityModeConception", "OnFertilityModeConception")
    RegisterForModEvent("FertilityModeImpregnate", "OnFertilityModeImpregnate")
    RegisterForModEvent("FertilityModeLabor", "OnFertilityModeLabor")
    RegisterForModEvent("FMPlusLabor", "OnFertilityModeLabor")
    RegisterForModEvent("FertilityModeAbort", "OnFertilityModeAbort")
    RegisterForModEvent("FMR_BabyStress", "OnFmrBabyStress")
    RegisterForModEvent("FMR_BabyRelief", "OnFmrBabyRelief")
    RegisterForModEvent("FMR_BabyDamage", "OnFmrBabyDamage")
    RegisterForModEvent("FMR_BabyDeath", "OnFmrBabyDeath")
    RegisterForModEvent("FMR_BabyMiscarriage", "OnFmrBabyMiscarriage")
    RegisterForModEvent("FMR_BabyStatus", "OnFmrBabyStatus")
    RegisterForModEvent("FMR_MotherDeath", "OnFmrMotherDeath")
    RegisterForModEvent("FMR_BabyTragedy", "OnFmrBabyTragedy")

    ; Optional OCum Ascended integration (silent no-op if OCum is not installed)
    UnregisterForModEvent("ocum_play_cum_shoot_effect")
    UnregisterForModEvent("ocum_applied_cum")
    RegisterForModEvent("ocum_play_cum_shoot_effect", "OnOCumShoot")
    RegisterForModEvent("ocum_applied_cum", "OnOCumApplied")

    ; NPC-to-NPC autonomous invite phase (v1.0.0)
    UnregisterForModEvent("ostim_npc_invite")
    RegisterForModEvent("ostim_npc_invite", "OnOStimNpcInvite")

    ; CBPC physics collisions (v1.1.0, zero JContainers dependency)
    UnregisterForModEvent("CBPCPlayerCollisionWithFemaleEvent")
    UnregisterForModEvent("CBPCPlayerCollisionWithMaleEvent")
    UnregisterForModEvent("CBPCPlayerGenitalCollisionWithFemaleEvent")
    UnregisterForModEvent("CBPCPlayerGenitalCollisionWithMaleEvent")
    RegisterForModEvent("CBPCPlayerCollisionWithFemaleEvent", "OnCbpcCollision")
    RegisterForModEvent("CBPCPlayerCollisionWithMaleEvent", "OnCbpcCollision")
    RegisterForModEvent("CBPCPlayerGenitalCollisionWithFemaleEvent", "OnCbpcGenitalCollision")
    RegisterForModEvent("CBPCPlayerGenitalCollisionWithMaleEvent", "OnCbpcGenitalCollision")

    ; Devious Devices Integration soft-hook (v1.1.0)
    UnregisterForModEvent("DDI_DeviceEquipped")
    UnregisterForModEvent("DDI_DeviceRemoved")
    RegisterForModEvent("DDI_DeviceEquipped", "OnDdiDeviceEquipped")
    RegisterForModEvent("DDI_DeviceRemoved", "OnDdiDeviceRemoved")

    ; Acheron defeat soft-hook (v1.1.0)
    If Game.GetModByName("Acheron.esm") != 255 || Game.GetModByName("Acheron.esp") != 255
        Acheron.RegisterForActorDefeated(Self)
    EndIf

    Debug.Trace("[CHIM-SharmatOStim] Mod events registered (OStim + Fertility Mode + OCum + NpcInvite + CBPC + DDI + Acheron).")
EndFunction

Function OnGameLoadedReset()
    EnsureArrays()

    ; Unlock every previously stashed NPC so stale locks never survive load/reload.
    Int i = 0
    While i < 40
        Actor stashed = _threadActors[i]
        If stashed != None
            If stashed != Game.GetPlayer()
                CHIM_API.SetMouthBusy(stashed, False)
                CHIM_API.SetAnimationBusy(stashed, False)
            EndIf
            CHIM_API.ClearActorState(stashed, "sharmat-ostim.in_scene")
            _threadActors[i] = None
        EndIf
        i += 1
    EndWhile

    i = 0
    While i < 8
        _threadActive[i] = False
        _threadStartEmitted[i] = False
        _threadIds[i] = -1
        _threadScenes[i] = ""
        _threadLastChangeSent[i] = 0.0
        _threadLastEndedAt[i] = 0.0
        _orgasmActors[i] = None
        _orgasmLastTimes[i] = 0.0
        _fertTurnActors[i] = None
        _fertTurnLastTimes[i] = 0.0
        i += 1
    EndWhile

    i = 0
    While i < 8
        Actor skActor = _skoomaSpeedActors[i]
        If skActor != None
            Float skDelta = _skoomaSpeedDeltas[i]
            If skDelta != 0.0
                skActor.ModActorValue("SpeedMult", -skDelta)
                skActor.DamageActorValue("CarryWeight", 0.01)
                skActor.RestoreActorValue("CarryWeight", 0.01)
            EndIf
            _skoomaSpeedActors[i] = None
        EndIf
        _skoomaSpeedDeltas[i] = 0.0
        i += 1
    EndWhile

    i = 0
    While i < 16
        _fertCacheActors[i] = None
        _fertCacheBuckets[i] = -1
        i += 1
    EndWhile

    i = 0
    While i < 4
        _confirmActive[i] = False
        _confirmTokens[i] = ""
        _confirmActor1[i] = None
        _confirmActor2[i] = None
        _confirmActor3[i] = None
        _confirmAct[i] = ""
        _confirmSceneTag[i] = ""
        i += 1
    EndWhile

    UnregisterForUpdate()

    i = 0
    While i < 8
        Actor exA = _excActors[i]
        If exA != None
            OActor.SetExcitementMultiplier(exA, _excOrigMults[i])
            _excActors[i] = None
        EndIf
        _excOrigMults[i] = 1.0
        Actor sapA = _sapCollapsedActors[i]
        If sapA != None
            CHIM_API.SetAnimationBusy(sapA, False)
            CHIM_API.ClearActorState(sapA, "sharmat-ostim.sap_collapsed")
            _sapCollapsedActors[i] = None
        EndIf
        _threadHotkeyOriginated[i] = False
        _threadStartedAt[i] = 0.0
        i += 1
    EndWhile

    i = 0
    While i < 8
        _cbpcActors[i] = None
        _cbpcLastTimes[i] = 0.0
        Actor gagA = _ddiGagActors[i]
        If gagA != None
            If gagA != Game.GetPlayer()
                CHIM_API.SetMouthBusy(gagA, False)
            EndIf
            _ddiGagActors[i] = None
        EndIf
        i += 1
    EndWhile

    CHIM_API.ClearActorStateForAll("sharmat-ostim.in_scene")
    CHIM_API.ClearActorStateForAll("sharmat-ostim.sap_collapsed")
    CHIM_API.ClearActorStateForAll("sharmat-ostim.ddi_devices")
    RegisterAllEvents()
    Debug.Trace("[CHIM-SharmatOStim] OnGameLoadedReset complete.")
EndFunction

; ============================================================
; OSTIM LIFECYCLE EVENT HANDLERS
; ============================================================

; Called immediately by CHIM_SharmatOStim after launching or warping a thread so
; _threadIds / _threadActors are always seeded even if OThread.GetActors returns empty
; or before ostim_start arrives.
Function RegisterLaunchedThread(Int tid, Actor[] roster, String sceneId)
    EnsureArrays()
    If tid < 0 || CountValidActors(roster) < 1
        Return
    EndIf

    Actor[] clean = CompactActors(roster, 5)
    If clean.Length < 1 || clean[0] == None
        Return
    EndIf
    Int slot = EnsureThreadSlot(tid)
    If !_threadActive[slot] || _threadIds[slot] != tid
        _threadStartEmitted[slot] = False
    EndIf

    If sceneId == ""
        sceneId = OThread.GetScene(tid)
    EndIf
    If sceneId == "" && _threadIds[slot] == tid
        sceneId = _threadScenes[slot]
    EndIf

    _threadActive[slot] = True
    _threadIds[slot] = tid
    _threadScenes[slot] = sceneId
    _threadHotkeyOriginated[slot] = False
    _threadStartedAt[slot] = Utility.GetCurrentRealTime()
    If tid >= 0 && tid < 8
        _threadLastEndedAt[tid] = 0.0
    EndIf
    StashActorsInSlot(slot, clean)
    ApplySceneLocks(clean, sceneId)

    If !_threadStartEmitted[slot]
        _threadStartEmitted[slot] = True
        _threadLastChangeSent[slot] = Utility.GetCurrentRealTime()
        EmitSceneStarted(tid, clean, sceneId)
    EndIf
    RegisterForSingleUpdate(15.0)
EndFunction

Function OnOStimPlayerStart(String eventName, String strArg, Float numArg, Form sender)
    HandleThreadStart(0, strArg)
EndFunction

Function OnOStimThreadStart(String eventName, String jsonStr, Float threadIdF, Form sender)
    HandleThreadStart(threadIdF as Int, jsonStr)
EndFunction

Function HandleThreadStart(Int tid, String jsonStr)
    EnsureArrays()
    Actor[] actors = ResolveActors(jsonStr, tid)
    If CountValidActors(actors) < 1
        Return
    EndIf

    Int slot = EnsureThreadSlot(tid)
    Bool wasRegistered = (_threadActive[slot] && _threadIds[slot] == tid)
    If !wasRegistered
        _threadStartEmitted[slot] = False
        _threadHotkeyOriginated[slot] = True
        _threadStartedAt[slot] = Utility.GetCurrentRealTime()
    EndIf

    String sceneId = ResolveSceneId(jsonStr, tid)
    If sceneId == "" && _threadIds[slot] == tid
        sceneId = _threadScenes[slot]
    EndIf

    Actor[] clean = CompactActors(actors, 5)
    If clean.Length < 1 || clean[0] == None
        Return
    EndIf
    _threadActive[slot] = True
    _threadIds[slot] = tid
    _threadScenes[slot] = sceneId
    If tid >= 0 && tid < 8
        _threadLastEndedAt[tid] = 0.0
    EndIf
    StashActorsInSlot(slot, clean)
    ApplySceneLocks(clean, sceneId)

    If !_threadStartEmitted[slot]
        _threadStartEmitted[slot] = True
        _threadLastChangeSent[slot] = Utility.GetCurrentRealTime()
        EmitSceneStarted(tid, clean, sceneId)
    EndIf
    RegisterForSingleUpdate(15.0)
EndFunction

Function ApplySceneLocks(Actor[] clean, String sceneId)
    String sceneName = SafeSceneName(sceneId)
    String summary = BuildStateSummary(sceneName, clean)
    Int i = 0
    While i < clean.Length
        Actor a = clean[i]
        If a != None
            If a != Game.GetPlayer()
                CHIM_API.SetAnimationBusy(a, True)
                CHIM_API.SetMouthBusy(a, IsActorMouthBusyInScene(a, sceneId, i))
            EndIf
            CHIM_API.SetActorState(a, "sharmat-ostim.in_scene", summary, 0)
        EndIf
        i += 1
    EndWhile
EndFunction

Function EmitSceneStarted(Int tid, Actor[] clean, String sceneId)
    String sceneName = SafeSceneName(sceneId)
    String tagsCsv = SafeSceneTagsCsv(sceneId)
    String[] roles = BuildParticipantRoles(clean.Length)
    If clean.Length != roles.Length || clean.Length < 1 || clean[0] == None
        Debug.Trace("[CHIM-SharmatOStim] Skipped scene_started: actors=" + clean.Length + " roles=" + roles.Length)
        Return
    EndIf

    Int sIdx = FindThreadSlot(tid)
    Bool isHotkey = False
    If sIdx >= 0
        isHotkey = _threadHotkeyOriginated[sIdx]
    EndIf
    Bool isNpcOnly = IsNpcOnlyRoster(clean)
    Int excAvg = ComputeAverageExcitement(clean)
    String hotkeyJson = "false"
    If isHotkey
        hotkeyJson = "true"
    EndIf
    String npcOnlyJson = "false"
    If isNpcOnly
        npcOnlyJson = "true"
    EndIf

    String participantsCsv = TruncateText(BuildParticipantsCsv(clean), 400)
    String mouthBusyCsv = TruncateText(BuildMouthBusyCsv(clean, sceneId), 400)
    String eventText = BuildParticipantsText(clean) + " began an OStim scene: " + sceneName + "."
    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"thread_id\":" + tid
    payloadJson += ",\"scene_id\":\"" + EscapeJson(sceneId)
    payloadJson += "\",\"scene_name\":\"" + EscapeJson(sceneName)
    payloadJson += "\",\"act_summary\":\"" + EscapeJson(TruncateText(tagsCsv, 180))
    payloadJson += "\",\"hotkey_started\":" + hotkeyJson
    payloadJson += ",\"npc_only\":" + npcOnlyJson
    payloadJson += ",\"excitement_avg\":" + excAvg
    payloadJson += ",\"participants\":\"" + EscapeJson(participantsCsv)
    payloadJson += "\",\"mouth_busy_names\":\"" + EscapeJson(mouthBusyCsv) + "\"}"

    CHIM_API.SendContextEvent("plugin.sharmat-ostim.scene_started", clean, roles, payloadJson)
EndFunction

Function OnOStimThreadSceneChanged(String eventName, String sceneId, Float threadIdF, Form sender)
    HandleSceneChanged(threadIdF as Int, sceneId)
EndFunction

Function OnOStimPlayerSceneChanged(String eventName, String sceneId, Float numArg, Form sender)
    HandleSceneChanged(0, sceneId)
EndFunction

Function HandleSceneChanged(Int tid, String sceneId)
    EnsureArrays()
    If sceneId == ""
        sceneId = OThread.GetScene(tid)
    EndIf

    Actor[] actors = ResolveActors("", tid)
    If CountValidActors(actors) < 1
        Return
    EndIf

    Actor[] clean = CompactActors(actors, 5)
    If clean.Length < 1 || clean[0] == None
        Return
    EndIf
    Int slot = EnsureThreadSlot(tid)
    If !_threadActive[slot] || _threadIds[slot] != tid
        _threadStartEmitted[slot] = False
    EndIf

    Bool sameScene = (_threadActive[slot] && _threadScenes[slot] == sceneId)
    _threadActive[slot] = True
    _threadIds[slot] = tid
    _threadScenes[slot] = sceneId
    StashActorsInSlot(slot, clean)

    ; Always update mouth-busy and animation locks immediately (no throttle).
    ApplySceneLocks(clean, sceneId)

    If !_threadStartEmitted[slot]
        _threadStartEmitted[slot] = True
        _threadLastChangeSent[slot] = Utility.GetCurrentRealTime()
        EmitSceneStarted(tid, clean, sceneId)
        Return
    EndIf

    ; Throttle context event emission so rapid animation cycling does not spam prompts/DB.
    Float now = Utility.GetCurrentRealTime()
    If sameScene && (now - _threadLastChangeSent[slot]) < 3.0
        Return
    EndIf
    If _threadLastChangeSent[slot] > 0.0 && (now - _threadLastChangeSent[slot]) < 3.0
        Return
    EndIf
    _threadLastChangeSent[slot] = now

    String sceneName = SafeSceneName(sceneId)
    String tagsCsv = SafeSceneTagsCsv(sceneId)
    String[] roles = BuildParticipantRoles(clean.Length)
    If clean.Length != roles.Length || clean.Length < 1 || clean[0] == None
        Debug.Trace("[CHIM-SharmatOStim] Skipped scene_changed: actors=" + clean.Length + " roles=" + roles.Length)
        Return
    EndIf

    Bool isNpcOnlyC = IsNpcOnlyRoster(clean)
    Int excAvgC = ComputeAverageExcitement(clean)
    String npcOnlyJsonC = "false"
    If isNpcOnlyC
        npcOnlyJsonC = "true"
    EndIf
    String eventText = BuildParticipantsText(clean) + " shifted the OStim scene to: " + sceneName + "."
    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"thread_id\":" + tid
    payloadJson += ",\"scene_id\":\"" + EscapeJson(sceneId)
    payloadJson += "\",\"scene_name\":\"" + EscapeJson(sceneName)
    payloadJson += "\",\"tags\":\"" + EscapeJson(TruncateText(tagsCsv, 180))
    payloadJson += "\",\"npc_only\":" + npcOnlyJsonC
    payloadJson += ",\"excitement_avg\":" + excAvgC
    payloadJson += ",\"participants\":\"" + EscapeJson(TruncateText(BuildParticipantsCsv(clean), 400))
    payloadJson += "\",\"mouth_busy_names\":\"" + EscapeJson(TruncateText(BuildMouthBusyCsv(clean, sceneId), 400)) + "\"}"

    CHIM_API.SendContextEvent("plugin.sharmat-ostim.scene_changed", clean, roles, payloadJson)
EndFunction

Function OnOStimActorOrgasm(String eventName, String strArg, Float numArg, Form sender)
    EnsureArrays()
    Actor orgasmer = sender as Actor
    If orgasmer == None
        Return
    EndIf

    Int tid = numArg as Int
    Int slot = FindThreadSlot(tid)
    ; OStimStandalone passes SceneID in strArg on ostim_actor_orgasm.
    String sceneId = strArg
    If sceneId == ""
        sceneId = OThread.GetScene(tid)
    EndIf
    If sceneId == "" && slot >= 0
        sceneId = _threadScenes[slot]
    EndIf
    String sceneName = SafeSceneName(sceneId)

    Actor[] participants = ResolveActors("", tid)
    Actor partner = FindPrimaryPartner(orgasmer, participants)
    If partner == None && tid == 0 && orgasmer != Game.GetPlayer()
        partner = Game.GetPlayer()
    EndIf

    String partnerName = ""
    If partner != None
        partnerName = partner.GetDisplayName()
    EndIf

    ; Build actor/role arrays without ever assigning or comparing an array to None
    ; (Caprica emits CAST <arrayTemp> None which corrupts Skyrim VM temp array slots).
    Actor[] evActors = OActorUtil.ToArray(orgasmer)
    String[] evRoles = new String[1]
    evRoles[0] = "actor"
    If partner != None && partner != orgasmer
        evActors = OActorUtil.ToArray(orgasmer, partner)
        evRoles = new String[2]
        evRoles[0] = "actor"
        evRoles[1] = "partner"
    EndIf

    String eventText = orgasmer.GetDisplayName() + " climaxed during an OStim scene"
    If partnerName != ""
        eventText += " with " + partnerName
    EndIf
    eventText += " (" + sceneName + ")."

    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"thread_id\":" + tid
    payloadJson += ",\"scene_id\":\"" + EscapeJson(sceneId)
    payloadJson += "\",\"scene_name\":\"" + EscapeJson(sceneName) + "\"}"
    If evActors.Length == evRoles.Length && evActors.Length >= 1
        CHIM_API.SendContextEvent("plugin.sharmat-ostim.actor_orgasm", evActors, evRoles, payloadJson)
    Else
        Debug.Trace("[CHIM-SharmatOStim] Skipped actor_orgasm: actors=" + evActors.Length + " roles=" + evRoles.Length)
    EndIf

    ; Request a short rate-limited dialogue turn for non-player actors with a free mouth out of combat.
    If orgasmer != Game.GetPlayer() && !CHIM_API.IsMouthBusy(orgasmer) && !orgasmer.IsInCombat()
        If CanRequestOrgasmTurn(orgasmer)
            MarkOrgasmTurn(orgasmer)
            String detailsJson = "{\"role\":\"self\",\"thread_id\":" + tid
            detailsJson += ",\"scene_id\":\"" + EscapeJson(sceneId)
            detailsJson += "\",\"scene_name\":\"" + EscapeJson(sceneName)
            detailsJson += "\",\"partner\":\"" + EscapeJson(partnerName) + "\"}"
            CHIM_API.RequestTurn(orgasmer, "plugin.sharmat-ostim.actor_orgasm", detailsJson, False)
        EndIf
    ElseIf orgasmer == Game.GetPlayer() && partner != None && partner != Game.GetPlayer() && !CHIM_API.IsMouthBusy(partner) && !partner.IsInCombat()
        If CanRequestOrgasmTurn(partner)
            MarkOrgasmTurn(partner)
            String pDetailsJson = "{\"role\":\"partner\",\"thread_id\":" + tid
            pDetailsJson += ",\"scene_id\":\"" + EscapeJson(sceneId)
            pDetailsJson += "\",\"scene_name\":\"" + EscapeJson(sceneName)
            pDetailsJson += "\",\"orgasmer\":\"" + EscapeJson(orgasmer.GetDisplayName())
            pDetailsJson += "\",\"partner\":\"" + EscapeJson(orgasmer.GetDisplayName()) + "\"}"
            CHIM_API.RequestTurn(partner, "plugin.sharmat-ostim.actor_orgasm", pDetailsJson, False)
        EndIf
    EndIf
EndFunction

Function OnOStimThreadEnd(String eventName, String jsonStr, Float threadIdF, Form sender)
    HandleThreadEnd(threadIdF as Int, jsonStr)
EndFunction

Function OnOStimPlayerEnd(String eventName, String jsonStr, Float numArg, Form sender)
    HandleThreadEnd(0, jsonStr)
EndFunction

Function HandleThreadEnd(Int tid, String jsonStr)
    EnsureArrays()
    Int slot = FindThreadSlot(tid)
    Float now = Utility.GetCurrentRealTime()
    ; Avoid duplicate scene_ended events when both ostim_end and ostim_thread_end fire for thread 0.
    If slot >= 0 && !_threadActive[slot]
        Return
    EndIf
    If tid >= 0 && tid < 8 && _threadLastEndedAt[tid] > 0.0 && (now - _threadLastEndedAt[tid]) < 4.0
        Return
    EndIf
    ; Record end timestamp and clear active flag BEFORE any latent calls to close re-entrancy windows.
    If tid >= 0 && tid < 8
        _threadLastEndedAt[tid] = now
    EndIf
    If slot >= 0
        _threadActive[slot] = False
    EndIf

    ; Prefer actors cached at scene_started/scene_changed before OStim tears down the thread.
    Actor[] actors = OActorUtil.EmptyArray()
    If slot >= 0
        actors = ReadSlotActors(slot)
    EndIf
    If CountValidActors(actors) < 1
        actors = ResolveActors(jsonStr, tid)
    EndIf
    String sceneId = ResolveSceneId(jsonStr, tid)
    If sceneId == "" && slot >= 0
        sceneId = _threadScenes[slot]
    EndIf
    String sceneName = SafeSceneName(sceneId)

    If slot >= 0
        _threadActive[slot] = False
        _threadStartEmitted[slot] = False
        _threadHotkeyOriginated[slot] = False
        _threadStartedAt[slot] = 0.0
        _threadIds[slot] = -1
        _threadScenes[slot] = ""
        _threadLastChangeSent[slot] = 0.0
        ClearSlotActors(slot)
    EndIf

    If CountValidActors(actors) < 1
        Return
    EndIf

    Actor[] clean = CompactActors(actors, 5)
    If clean.Length < 1 || clean[0] == None
        Return
    EndIf
    Int i = 0
    While i < clean.Length
        Actor a = clean[i]
        If a != None
            RestoreExcitementMultiplier(a)
            If a != Game.GetPlayer()
                CHIM_API.SetMouthBusy(a, False)
                CHIM_API.SetAnimationBusy(a, False)
            EndIf
            CHIM_API.ClearActorState(a, "sharmat-ostim.in_scene")
        EndIf
        i += 1
    EndWhile

    String[] roles = BuildParticipantRoles(clean.Length)
    If clean.Length != roles.Length || clean.Length < 1
        Debug.Trace("[CHIM-SharmatOStim] Skipped scene_ended: actors=" + clean.Length + " roles=" + roles.Length)
        Return
    EndIf

    String eventText = BuildParticipantsText(clean) + " ended the OStim scene (" + sceneName + ")."
    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"thread_id\":" + tid
    payloadJson += ",\"scene_id\":\"" + EscapeJson(sceneId)
    payloadJson += "\",\"scene_name\":\"" + EscapeJson(sceneName) + "\"}"
    CHIM_API.SendContextEvent("plugin.sharmat-ostim.scene_ended", clean, roles, payloadJson)
EndFunction

; ============================================================
; PLAYER CONFIRMATION QUEUE
; ============================================================

Bool Function QueueConfirmedLaunch(Actor primaryActor, Actor targetActor, Actor thirdActor, String actKey, String sceneTag)
    EnsureArrays()
    Int slot = -1
    Int i = 0
    While i < 4
        If !_confirmActive[i]
            slot = i
            i = 4
        Else
            i += 1
        EndIf
    EndWhile
    If slot < 0
        Return False
    EndIf

    _confirmCounter += 1
    String token = "sharmat_cfm_" + _confirmCounter
    _confirmActive[slot] = True
    _confirmTokens[slot] = token
    _confirmActor1[slot] = primaryActor
    _confirmActor2[slot] = targetActor
    _confirmActor3[slot] = thirdActor
    _confirmAct[slot] = actKey
    _confirmSceneTag[slot] = sceneTag

    String promptText = primaryActor.GetDisplayName() + " wants to start " + actKey
    If targetActor != None
        promptText += " with " + targetActor.GetDisplayName()
    EndIf
    If thirdActor != None
        promptText += " and " + thirdActor.GetDisplayName()
    EndIf
    promptText += "."

    If !CHIM_API.Confirm(primaryActor, promptText, token)
        _confirmActive[slot] = False
        _confirmTokens[slot] = ""
        _confirmActor1[slot] = None
        _confirmActor2[slot] = None
        _confirmActor3[slot] = None
        Return False
    EndIf
    Return True
EndFunction

Function OnChimConfirmed(String eventName, String token, Float numArg, Form sender)
    EnsureArrays()
    Int i = 0
    While i < 4
        If _confirmActive[i] && _confirmTokens[i] == token
            Actor a1 = _confirmActor1[i]
            Actor a2 = _confirmActor2[i]
            Actor a3 = _confirmActor3[i]
            String actKey = _confirmAct[i]
            String sceneTag = _confirmSceneTag[i]

            _confirmActive[i] = False
            _confirmTokens[i] = ""
            _confirmActor1[i] = None
            _confirmActor2[i] = None
            _confirmActor3[i] = None
            _confirmAct[i] = ""
            _confirmSceneTag[i] = ""

            If (numArg as Int) == 1 && a1 != None && a2 != None
                CHIM_SharmatOStim.LaunchConfirmedScene(a1, a2, a3, actKey, sceneTag)
            EndIf
            Return
        EndIf
        i += 1
    EndWhile
EndFunction

; ============================================================
; SAFE TRACKED UNDRESS / REDRESS (OUTSIDE OSTIM)
; ============================================================

Int Function UndressActorTracked(Actor akActor)
    EnsureArrays()
    If akActor == None
        Return 0
    EndIf

    If OActor.IsInOStim(akActor)
        OActor.Undress(akActor)
        Return 1
    EndIf

    Int slot = FindOrAllocUndressSlot(akActor)
    If slot < 0
        Return -1
    EndIf

    Armor[] worn = OUndress.GetWornItems(akActor)
    Int removed = 0
    Int baseIdx = slot * 16
    Int i = 0
    While i < worn.Length
        Armor piece = worn[i]
        If piece != None && OUndress.CanUndress(piece) && !OUndress.IsWig(akActor, piece)
            akActor.UnequipItemEx(piece)
            If StoreTrackedArmor(baseIdx, piece)
                removed += 1
            EndIf
        EndIf
        i += 1
    EndWhile
    Return removed
EndFunction

Int Function RedressActorTracked(Actor akActor)
    EnsureArrays()
    If akActor == None
        Return 0
    EndIf

    If OActor.IsInOStim(akActor)
        OActor.Redress(akActor)
        Return 1
    EndIf

    Int slot = FindUndressSlot(akActor)
    If slot < 0
        Return 0
    EndIf

    Int baseIdx = slot * 16
    Int restored = 0
    Int j = 0
    While j < 16
        Armor piece = _undressItems[baseIdx + j]
        If piece != None
            akActor.EquipItemEx(piece)
            _undressItems[baseIdx + j] = None
            restored += 1
        EndIf
        j += 1
    EndWhile
    _undressActors[slot] = None
    Return restored
EndFunction

Int Function FindUndressSlot(Actor akActor)
    Int i = 0
    While i < 8
        If _undressActors[i] == akActor
            Return i
        EndIf
        i += 1
    EndWhile
    Return -1
EndFunction

Int Function FindOrAllocUndressSlot(Actor akActor)
    Int existing = FindUndressSlot(akActor)
    If existing >= 0
        Return existing
    EndIf
    Int i = 0
    While i < 8
        If _undressActors[i] == None
            _undressActors[i] = akActor
            Return i
        EndIf
        i += 1
    EndWhile
    Return -1
EndFunction

Bool Function StoreTrackedArmor(Int baseIdx, Armor piece)
    Int j = 0
    While j < 16
        If _undressItems[baseIdx + j] == piece
            Return True
        EndIf
        If _undressItems[baseIdx + j] == None
            _undressItems[baseIdx + j] = piece
            Return True
        EndIf
        j += 1
    EndWhile
    Return False
EndFunction

; ============================================================
; INTERNAL HELPERS
; ============================================================

Int Function FindThreadSlot(Int tid)
    Int i = 0
    While i < 8
        If _threadIds[i] == tid
            Return i
        EndIf
        i += 1
    EndWhile
    Return -1
EndFunction

Int Function EnsureThreadSlot(Int tid)
    Int existing = FindThreadSlot(tid)
    If existing >= 0
        Return existing
    EndIf
    Int i = 0
    While i < 8
        If !_threadActive[i]
            Return i
        EndIf
        i += 1
    EndWhile
    Return 0
EndFunction

Function StashActorsInSlot(Int slot, Actor[] actors)
    Int baseIdx = slot * 5
    Int i = 0
    While i < 5
        If i < actors.Length
            _threadActors[baseIdx + i] = actors[i]
        Else
            _threadActors[baseIdx + i] = None
        EndIf
        i += 1
    EndWhile
EndFunction

Function ClearSlotActors(Int slot)
    Int baseIdx = slot * 5
    Int i = 0
    While i < 5
        _threadActors[baseIdx + i] = None
        i += 1
    EndWhile
EndFunction

Actor[] Function ReadSlotActors(Int slot)
    Int baseIdx = slot * 5
    Actor a0 = _threadActors[baseIdx]
    Actor a1 = _threadActors[baseIdx + 1]
    Actor a2 = _threadActors[baseIdx + 2]
    Actor a3 = _threadActors[baseIdx + 3]
    Actor a4 = _threadActors[baseIdx + 4]
    If !IsValidParticipant(a0)
        a0 = None
    EndIf
    If !IsValidParticipant(a1)
        a1 = None
    EndIf
    If !IsValidParticipant(a2)
        a2 = None
    EndIf
    If !IsValidParticipant(a3)
        a3 = None
    EndIf
    If !IsValidParticipant(a4)
        a4 = None
    EndIf
    If a0 == None && a1 == None && a2 == None && a3 == None && a4 == None
        Return OActorUtil.EmptyArray()
    EndIf
    Return OActorUtil.ToArray(a0, a1, a2, a3, a4)
EndFunction

Actor[] Function ResolveActors(String jsonStr, Int tid)
    ; Never assign or compare arrays to None (Caprica CAST <arrayTemp> None bug).
    Actor[] actors = OActorUtil.EmptyArray()
    If jsonStr != "" && StringUtil.GetNthChar(jsonStr, 0) == "{"
        actors = OJSON.GetActors(jsonStr)
    EndIf
    If CountValidActors(actors) < 1
        actors = OThread.GetActors(tid)
    EndIf
    If CountValidActors(actors) < 1
        Actor[] indexed = new Actor[5]
        Int idx = 0
        While idx < 5
            indexed[idx] = OThread.GetActor(tid, idx)
            idx += 1
        EndWhile
        actors = CompactActors(indexed, 5)
    EndIf
    If CountValidActors(actors) < 1
        Int slot = FindThreadSlot(tid)
        If slot >= 0
            actors = ReadSlotActors(slot)
        EndIf
    EndIf
    Return actors
EndFunction

String Function ResolveSceneId(String jsonStr, Int tid)
    String sceneId = ""
    If jsonStr != "" && StringUtil.GetNthChar(jsonStr, 0) == "{"
        sceneId = OJSON.GetScene(jsonStr)
    EndIf
    If sceneId == ""
        sceneId = OThread.GetScene(tid)
    EndIf
    If sceneId == "" && jsonStr != "" && StringUtil.GetNthChar(jsonStr, 0) != "{"
        sceneId = jsonStr
    EndIf
    Return sceneId
EndFunction

Bool Function IsValidParticipant(Actor a)
    Return a != None && !a.IsDeleted() && a.GetFormID() != 0 && a.GetDisplayName() != ""
EndFunction

Int Function CountValidActors(Actor[] actors)
    Int n = 0
    Int i = 0
    While i < actors.Length
        If IsValidParticipant(actors[i])
            n += 1
        EndIf
        i += 1
    EndWhile
    Return n
EndFunction

Actor[] Function CompactActors(Actor[] actors, Int maxCount)
    Actor a0 = None
    Actor a1 = None
    Actor a2 = None
    Actor a3 = None
    Actor a4 = None
    Int count = 0
    Int limit = maxCount
    If limit > 5
        limit = 5
    EndIf
    Int i = 0
    While i < actors.Length && count < limit
        Actor candidate = actors[i]
        If IsValidParticipant(candidate)
            If count == 0
                a0 = candidate
            ElseIf count == 1
                a1 = candidate
            ElseIf count == 2
                a2 = candidate
            ElseIf count == 3
                a3 = candidate
            Else
                a4 = candidate
            EndIf
            count += 1
        EndIf
        i += 1
    EndWhile
    If count == 0
        Return OActorUtil.EmptyArray()
    EndIf
    Return OActorUtil.ToArray(a0, a1, a2, a3, a4)
EndFunction

Actor Function FindPrimaryPartner(Actor selfActor, Actor[] participants)
    Int i = 0
    While i < participants.Length
        If participants[i] != None && participants[i] != selfActor
            Return participants[i]
        EndIf
        i += 1
    EndWhile
    Return None
EndFunction

Bool Function IsActorMouthBusyInScene(Actor akActor, String sceneId, Int actorIndex)
    If akActor == None
        Return False
    EndIf
    If OActor.HasExpressionOverride(akActor)
        Return True
    EndIf
    If sceneId == ""
        Return False
    EndIf
    String oralCsv = "blowjob,cunnilingus,deepthroat,lickingpenis,lickingtesticles,anilingus,kissing,frenchkissing"
    Return OMetadata.FindAnyActionForActorCSV(sceneId, actorIndex, oralCsv) >= 0
EndFunction

String Function SafeSceneName(String sceneId)
    If sceneId == ""
        Return "intimate scene"
    EndIf
    String name = OMetadata.GetName(sceneId)
    If name != ""
        Return name
    EndIf
    Return sceneId
EndFunction

String Function SafeSceneTagsCsv(String sceneId)
    ; Never compare arrays to None under Caprica.
    If sceneId == ""
        Return ""
    EndIf
    String[] tags = OMetadata.GetSceneTags(sceneId)
    If tags.Length == 0
        Return ""
    EndIf
    String result = ""
    Int i = 0
    While i < tags.Length && i < 12
        If tags[i] != ""
            If result != ""
                result += ","
            EndIf
            result += tags[i]
        EndIf
        i += 1
    EndWhile
    Return result
EndFunction

String[] Function BuildParticipantRoles(Int count)
    If count < 1
        count = 1
    ElseIf count > 5
        count = 5
    EndIf

    String[] roles = new String[1]
    If count == 1
        roles[0] = "initiator"
    ElseIf count == 2
        roles = new String[2]
        roles[0] = "initiator"
        roles[1] = "partner"
    ElseIf count == 3
        roles = new String[3]
        roles[0] = "initiator"
        roles[1] = "partner"
        roles[2] = "third"
    ElseIf count == 4
        roles = new String[4]
        roles[0] = "initiator"
        roles[1] = "partner"
        roles[2] = "third"
        roles[3] = "fourth"
    Else
        roles = new String[5]
        roles[0] = "initiator"
        roles[1] = "partner"
        roles[2] = "third"
        roles[3] = "fourth"
        roles[4] = "fifth"
    EndIf
    Return roles
EndFunction

String Function BuildParticipantsText(Actor[] actors)
    String out = ""
    Int i = 0
    While i < actors.Length
        If i > 0
            out += ", "
        EndIf
        out += actors[i].GetDisplayName()
        i += 1
    EndWhile
    Return out
EndFunction

String Function BuildStateSummary(String sceneName, Actor[] actors)
    String text = "in OStim scene (" + sceneName + ")"
    If actors.Length >= 2
        text += " with " + BuildParticipantsText(actors)
    EndIf
    Return TruncateText(text, 155)
EndFunction

String Function BuildParticipantsCsv(Actor[] actors)
    String csv = ""
    Int i = 0
    While i < actors.Length
        If i > 0
            csv += ","
        EndIf
        csv += actors[i].GetDisplayName()
        i += 1
    EndWhile
    Return csv
EndFunction

String Function BuildMouthBusyCsv(Actor[] actors, String sceneId)
    String csv = ""
    Int i = 0
    While i < actors.Length
        If actors[i] != Game.GetPlayer() && IsActorMouthBusyInScene(actors[i], sceneId, i)
            If csv != ""
                csv += ","
            EndIf
            csv += actors[i].GetDisplayName()
        EndIf
        i += 1
    EndWhile
    Return csv
EndFunction

Bool Function CanRequestOrgasmTurn(Actor akActor)
    Float now = Utility.GetCurrentRealTime()
    Int i = 0
    While i < 8
        If _orgasmActors[i] == akActor
            Return (now - _orgasmLastTimes[i]) >= 15.0
        EndIf
        i += 1
    EndWhile
    Return True
EndFunction

Function MarkOrgasmTurn(Actor akActor)
    Float now = Utility.GetCurrentRealTime()
    Int emptyIdx = -1
    Int i = 0
    While i < 8
        If _orgasmActors[i] == akActor
            _orgasmLastTimes[i] = now
            Return
        EndIf
        If emptyIdx < 0 && _orgasmActors[i] == None
            emptyIdx = i
        EndIf
        i += 1
    EndWhile
    If emptyIdx >= 0
        _orgasmActors[emptyIdx] = akActor
        _orgasmLastTimes[emptyIdx] = now
    Else
        _orgasmActors[0] = akActor
        _orgasmLastTimes[0] = now
    EndIf
EndFunction

String Function TruncateText(String s, Int maxChars)
    If StringUtil.GetLength(s) <= maxChars
        Return s
    EndIf
    Return StringUtil.Substring(s, 0, maxChars)
EndFunction

String Function EscapeJson(String s)
    Int len = StringUtil.GetLength(s)
    If len == 0
        Return ""
    EndIf
    String out = ""
    Int i = 0
    While i < len
        String ch = StringUtil.GetNthChar(s, i)
        Int code = StringUtil.AsOrd(ch)
        If ch == "\\"
            out += "\\\\"
        ElseIf ch == "\""
            out += "\\\""
        ElseIf code < 32
            out += " "
        Else
            out += ch
        EndIf
        i += 1
    EndWhile
    Return out
EndFunction

; ============================================================
; FERTILITY MODE RELOADED (CURRENT) + FMR NG EVENT HANDLERS
; All callbacks use Function..EndFunction for Caprica safety.
; Zero array = None / array == None comparisons anywhere.
; ============================================================

Function OnFmrImmersiveEffectsUpdate(Form akActor, Int factionRank)
    HandleFmrStatus(akActor as Actor, factionRank, "")
EndFunction

Function OnFmrActorStatus(Form akActor, Int factionRank, String fatherName, Int fatherRaceId)
    HandleFmrStatus(akActor as Actor, factionRank, fatherName)
EndFunction

Function OnFertilityModeImpregnate(Form akMother)
    HandleFmrStatus(akMother as Actor, 1, "")
EndFunction

Function HandleFmrStatus(Actor mother, Int factionRank, String fatherName)
    EnsureArrays()
    If mother == None
        Return
    EndIf

    Int bucket = FertilityBucketForRank(factionRank)
    If bucket < 0
        Return
    EndIf

    ; Deduplicate noisy repeated ticks unless a father name is newly supplied.
    If fatherName == "" && HasFertilityCacheMatch(mother, bucket)
        Return
    EndIf
    StoreFertilityCache(mother, bucket)

    String stage = "cleared"
    Int progress = 0
    Int recoveryDay = 0
    String cyclePhase = ""
    String summary = ""
    String eventText = ""

    If factionRank == 0
        stage = "cleared"
        CHIM_API.ClearActorState(mother, "sharmat-ostim.fertility")
        eventText = mother.GetDisplayName() + "'s fertility status was cleared."
    ElseIf factionRank >= 1 && factionRank <= 100
        stage = "pregnant"
        progress = factionRank
        summary = "pregnant (" + progress + "%)"
        If fatherName != ""
            summary += " with " + fatherName
        EndIf
        CHIM_API.SetActorState(mother, "sharmat-ostim.fertility", TruncateText(summary, 155), 0)
        eventText = mother.GetDisplayName() + " is " + summary + "."
    ElseIf factionRank >= 120 && factionRank <= 127
        stage = "pregnant"
        progress = 100
        summary = "full term / overdue"
        If fatherName != ""
            summary += " (" + fatherName + ")"
        EndIf
        CHIM_API.SetActorState(mother, "sharmat-ostim.fertility", TruncateText(summary, 155), 0)
        eventText = mother.GetDisplayName() + " is full term and close to labor."
    ElseIf factionRank >= 101 && factionRank <= 115
        stage = "recovery"
        recoveryDay = factionRank - 100
        summary = "postpartum recovery (day " + recoveryDay + ")"
        CHIM_API.SetActorState(mother, "sharmat-ostim.fertility", summary, 0)
        eventText = mother.GetDisplayName() + " is in postpartum recovery (day " + recoveryDay + ")."
    ElseIf factionRank == 116
        stage = "cycle"
        cyclePhase = "menses"
        CHIM_API.SetActorState(mother, "sharmat-ostim.fertility", "cycle: menstruation", 0)
        eventText = mother.GetDisplayName() + " is menstruating."
    ElseIf factionRank == 117
        stage = "cycle"
        cyclePhase = "follicular"
        CHIM_API.ClearActorState(mother, "sharmat-ostim.fertility")
        eventText = mother.GetDisplayName() + " returned to baseline cycle."
    ElseIf factionRank == 118
        stage = "cycle"
        cyclePhase = "ovulation"
        CHIM_API.SetActorState(mother, "sharmat-ostim.fertility", "cycle: ovulating", 0)
        eventText = mother.GetDisplayName() + " is ovulating."
    ElseIf factionRank == 119
        stage = "cycle"
        cyclePhase = "pms"
        CHIM_API.SetActorState(mother, "sharmat-ostim.fertility", "cycle: luteal/PMS", 0)
        eventText = mother.GetDisplayName() + " is in her luteal/PMS phase."
    EndIf

    Actor[] evActors = new Actor[1]
    evActors[0] = mother
    String[] evRoles = new String[1]
    evRoles[0] = "mother"

    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"stage\":\"" + stage
    payloadJson += "\",\"progress\":" + progress
    payloadJson += ",\"recovery_day\":" + recoveryDay
    payloadJson += ",\"cycle_phase\":\"" + cyclePhase
    payloadJson += "\",\"father_name\":\"" + EscapeJson(TruncateText(fatherName, 120)) + "\"}"

    CHIM_API.SendContextEvent("plugin.sharmat-ostim.fertility_status", evActors, evRoles, payloadJson)
EndFunction

Function OnFertilityModeConception(String eventName, Form akMother, String motherName, String fatherName, Int trackingIndex)
    EnsureArrays()
    Actor mother = akMother as Actor
    If mother == None
        Return
    EndIf

    ClearFertilityCache(mother)
    String summary = "pregnant (early)"
    If fatherName != ""
        summary += " with " + fatherName
    EndIf
    CHIM_API.SetActorState(mother, "sharmat-ostim.fertility", TruncateText(summary, 155), 0)

    String eventText = mother.GetDisplayName() + " conceived a child"
    If fatherName != ""
        eventText += " with " + fatherName
    EndIf
    eventText += "."

    Actor[] evActors = new Actor[1]
    evActors[0] = mother
    String[] evRoles = new String[1]
    evRoles[0] = "mother"

    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"father_name\":\"" + EscapeJson(TruncateText(fatherName, 120))
    payloadJson += "\",\"mother_name\":\"" + EscapeJson(TruncateText(motherName, 120)) + "\"}"

    CHIM_API.SendContextEvent("plugin.sharmat-ostim.fertility_conception", evActors, evRoles, payloadJson)
EndFunction

Function OnFertilityModeLabor(String eventName, Form akMother, Int trackingIndex)
    EnsureArrays()
    Actor mother = akMother as Actor
    If mother == None
        Return
    EndIf

    ClearFertilityCache(mother)
    CHIM_API.SetActorState(mother, "sharmat-ostim.fertility", "in labor / giving birth", 0)

    Actor[] evActors = new Actor[1]
    evActors[0] = mother
    String[] evRoles = new String[1]
    evRoles[0] = "mother"

    String eventText = mother.GetDisplayName() + " went into labor and gave birth."
    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"tracking_index\":" + trackingIndex + "}"
    CHIM_API.SendContextEvent("plugin.sharmat-ostim.fertility_labor", evActors, evRoles, payloadJson)

    If mother != Game.GetPlayer() && !CHIM_API.IsMouthBusy(mother)
        If CanRequestFertilityTurn(mother)
            MarkFertilityTurn(mother)
            CHIM_API.RequestTurn(mother, "plugin.sharmat-ostim.fertility_labor", "{}", False)
        EndIf
    EndIf
EndFunction

Function OnFertilityModeAbort(Form akMother)
    EmitFertilityLoss(akMother as Actor, "aborted", "aborted")
EndFunction

Function OnFmrBabyDeath(Form akMother, String cause)
    EmitFertilityLoss(akMother as Actor, "baby_death", cause)
EndFunction

Function OnFmrBabyMiscarriage(Form akMother, String cause)
    EmitFertilityLoss(akMother as Actor, "miscarriage", cause)
EndFunction

Function EmitFertilityLoss(Actor mother, String eventKind, String cause)
    EnsureArrays()
    If mother == None
        Return
    EndIf

    ClearFertilityCache(mother)
    CHIM_API.ClearActorState(mother, "sharmat-ostim.fertility")

    Actor[] evActors = new Actor[1]
    evActors[0] = mother
    String[] evRoles = new String[1]
    evRoles[0] = "mother"

    String eventText = mother.GetDisplayName() + " suffered a pregnancy or infant loss (" + eventKind
    If cause != ""
        eventText += ": " + cause
    EndIf
    eventText += ")."

    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"event_kind\":\"" + EscapeJson(eventKind)
    payloadJson += "\",\"cause\":\"" + EscapeJson(TruncateText(cause, 120)) + "\"}"
    CHIM_API.SendContextEvent("plugin.sharmat-ostim.fertility_baby_loss", evActors, evRoles, payloadJson)

    If (eventKind == "baby_death" || eventKind == "miscarriage") && mother != Game.GetPlayer() && !CHIM_API.IsMouthBusy(mother)
        If CanRequestFertilityTurn(mother)
            MarkFertilityTurn(mother)
            String detailsJson = "{\"event_kind\":\"" + EscapeJson(eventKind)
            detailsJson += "\",\"cause\":\"" + EscapeJson(TruncateText(cause, 120)) + "\"}"
            CHIM_API.RequestTurn(mother, "plugin.sharmat-ostim.fertility_baby_loss", detailsJson, False)
        EndIf
    EndIf
EndFunction

Function OnFmrBabyStress(Form akMother, String cause, Int severity, Int foodPct, Int healthPct)
    EmitFertilityBabyStress(akMother as Actor, "stress", cause, severity, healthPct)
EndFunction

Function OnFmrBabyRelief(Form akMother, String cause, Int severity, Int foodPct, Int healthPct)
    EmitFertilityBabyStress(akMother as Actor, "relief", cause, severity, healthPct)
EndFunction

Function OnFmrBabyDamage(Form akMother, Int damage, Int remainingHealth)
    Actor mother = akMother as Actor
    EmitFertilityBabyStress(mother, "damage", "injury", damage, remainingHealth)
    If mother != None && remainingHealth < 30 && mother != Game.GetPlayer() && !CHIM_API.IsMouthBusy(mother)
        If CanRequestFertilityTurn(mother)
            MarkFertilityTurn(mother)
            String detailsJson = "{\"event_kind\":\"damage\",\"cause\":\"injury\",\"health_pct\":" + remainingHealth + "}"
            CHIM_API.RequestTurn(mother, "plugin.sharmat-ostim.fertility_baby_stress", detailsJson, False)
        EndIf
    EndIf
EndFunction

Function OnFmrBabyStatus(Form akMother, Int babyAgeDays, Int babyHealth, Int daysRemaining)
    If babyAgeDays != 1 && babyAgeDays != 7 && daysRemaining > 3
        Return
    EndIf
    EmitFertilityBabyStress(akMother as Actor, "status", "day_" + babyAgeDays, babyAgeDays, babyHealth)
EndFunction

Function EmitFertilityBabyStress(Actor mother, String eventKind, String cause, Int severity, Int healthPct)
    EnsureArrays()
    If mother == None
        Return
    EndIf

    Actor[] evActors = new Actor[1]
    evActors[0] = mother
    String[] evRoles = new String[1]
    evRoles[0] = "mother"

    String eventText = mother.GetDisplayName() + " fertility baby event (" + eventKind
    If cause != ""
        eventText += ": " + cause
    EndIf
    eventText += ", health=" + healthPct + "%)."

    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"event_kind\":\"" + EscapeJson(eventKind)
    payloadJson += "\",\"cause\":\"" + EscapeJson(TruncateText(cause, 120))
    payloadJson += "\",\"severity\":" + severity
    payloadJson += ",\"health_pct\":" + healthPct + "}"
    CHIM_API.SendContextEvent("plugin.sharmat-ostim.fertility_baby_stress", evActors, evRoles, payloadJson)
EndFunction

Function OnFmrMotherDeath(Form akMother, Int wasPregnant, Int hadBaby)
    EnsureArrays()
    Actor mother = akMother as Actor
    If mother == None || (wasPregnant == 0 && hadBaby == 0)
        Return
    EndIf

    ClearFertilityCache(mother)
    CHIM_API.ClearActorState(mother, "sharmat-ostim.fertility")

    String kind = "with_baby"
    If wasPregnant != 0
        kind = "pregnant"
    EndIf

    Actor[] evActors = new Actor[1]
    evActors[0] = mother
    String[] evRoles = new String[1]
    evRoles[0] = "mother"

    String eventText = mother.GetDisplayName() + " died (" + kind + ")."
    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"event_kind\":\"mother_death\",\"kind\":\"" + kind
    payloadJson += "\",\"killer_name\":\"\"}"
    CHIM_API.SendContextEvent("plugin.sharmat-ostim.fertility_tragedy", evActors, evRoles, payloadJson)
EndFunction

Function OnFmrBabyTragedy(Form akMother, Form akKiller, String killerName, String kind)
    EnsureArrays()
    Actor mother = akMother as Actor
    If mother == None
        Return
    EndIf

    Actor killer = akKiller as Actor
    Actor[] evActors = OActorUtil.ToArray(mother)
    String[] evRoles = new String[1]
    evRoles[0] = "mother"
    If killer != None && killer != mother
        evActors = OActorUtil.ToArray(mother, killer)
        evRoles = new String[2]
        evRoles[0] = "mother"
        evRoles[1] = "killer"
    EndIf

    String eventText = mother.GetDisplayName() + " suffered a tragedy involving her child"
    If kind != ""
        eventText += " (" + kind + ")"
    EndIf
    If killerName != ""
        eventText += " caused by " + killerName
    EndIf
    eventText += "."

    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"event_kind\":\"baby_tragedy\",\"kind\":\"" + EscapeJson(TruncateText(kind, 80))
    payloadJson += "\",\"killer_name\":\"" + EscapeJson(TruncateText(killerName, 120)) + "\"}"
    If evActors.Length == evRoles.Length && evActors.Length >= 1
        CHIM_API.SendContextEvent("plugin.sharmat-ostim.fertility_tragedy", evActors, evRoles, payloadJson)
    EndIf
EndFunction

Int Function FertilityBucketForRank(Int rank)
    If rank == 0
        Return 0
    ElseIf rank >= 1 && rank <= 90
        Return ((rank - 1) / 10) + 1
    ElseIf rank >= 91 && rank <= 100
        Return 11
    ElseIf rank >= 120 && rank <= 127
        Return 11
    ElseIf rank >= 101 && rank <= 119
        Return rank
    EndIf
    Return -1
EndFunction

Bool Function HasFertilityCacheMatch(Actor akActor, Int bucket)
    Int i = 0
    While i < 16
        If _fertCacheActors[i] == akActor && _fertCacheBuckets[i] == bucket
            Return True
        EndIf
        i += 1
    EndWhile
    Return False
EndFunction

Function StoreFertilityCache(Actor akActor, Int bucket)
    Int emptyIdx = -1
    Int i = 0
    While i < 16
        If _fertCacheActors[i] == akActor
            _fertCacheBuckets[i] = bucket
            Return
        EndIf
        If emptyIdx < 0 && _fertCacheActors[i] == None
            emptyIdx = i
        EndIf
        i += 1
    EndWhile
    If emptyIdx >= 0
        _fertCacheActors[emptyIdx] = akActor
        _fertCacheBuckets[emptyIdx] = bucket
    Else
        _fertCacheActors[0] = akActor
        _fertCacheBuckets[0] = bucket
    EndIf
EndFunction

Function ClearFertilityCache(Actor akActor)
    Int i = 0
    While i < 16
        If _fertCacheActors[i] == akActor
            _fertCacheActors[i] = None
            _fertCacheBuckets[i] = -1
            Return
        EndIf
        i += 1
    EndWhile
EndFunction

Bool Function CanRequestFertilityTurn(Actor akActor)
    Float now = Utility.GetCurrentRealTime()
    Int i = 0
    While i < 8
        If _fertTurnActors[i] == akActor
            Return (now - _fertTurnLastTimes[i]) >= 30.0
        EndIf
        i += 1
    EndWhile
    Return True
EndFunction

Function MarkFertilityTurn(Actor akActor)
    Float now = Utility.GetCurrentRealTime()
    Int emptyIdx = -1
    Int i = 0
    While i < 8
        If _fertTurnActors[i] == akActor
            _fertTurnLastTimes[i] = now
            Return
        EndIf
        If emptyIdx < 0 && _fertTurnActors[i] == None
            emptyIdx = i
        EndIf
        i += 1
    EndWhile
    If emptyIdx >= 0
        _fertTurnActors[emptyIdx] = akActor
        _fertTurnLastTimes[emptyIdx] = now
    Else
        _fertTurnActors[0] = akActor
        _fertTurnLastTimes[0] = now
    EndIf
EndFunction

; ============================================================
; SKOOMA IN-WORLD PHYSICAL EFFECTS (v0.6.0)
; Tracks SpeedMult deltas per actor so sober/detox/save-load restores cleanly.
; ============================================================

String Function ApplySkoomaFx(Actor akActor, String idleName, Float targetDelta, Bool doReset, Bool doCollapse = False, Bool doRouse = False)
    EnsureArrays()
    If akActor == None || akActor.IsDead()
        Return "skipped:dead_or_missing"
    EndIf

    If doCollapse
        If OActor.GetThreadID(akActor) < 0 && !akActor.IsInCombat()
            akActor.PushActorAway(akActor, 0.8)
            Debug.SendAnimationEvent(akActor, "IdleSleepNod")
            CHIM_API.SetAnimationBusy(akActor, True)
            CHIM_API.SetActorState(akActor, "sharmat-ostim.sap_collapsed", "collapsed in a Sleeping Tree Sap stupor", 0)
            StashSapCollapsed(akActor)
            Return "fx:sap_collapsed"
        EndIf
        Return "skipped:sap_collapse_busy"
    EndIf

    If doRouse || doReset
        RemoveSapCollapsed(akActor)
        CHIM_API.SetAnimationBusy(akActor, False)
        CHIM_API.ClearActorState(akActor, "sharmat-ostim.sap_collapsed")
        If doRouse
            Debug.SendAnimationEvent(akActor, "IdleForceDefaultState")
            Return "fx:sap_roused"
        EndIf
    EndIf

    Float clamped = targetDelta
    If doReset || clamped < 0.0
        clamped = 0.0
    ElseIf clamped > 35.0
        clamped = 35.0
    EndIf

    Int slot = -1
    Int emptySlot = -1
    Int i = 0
    While i < 8
        If _skoomaSpeedActors[i] == akActor
            slot = i
        ElseIf emptySlot < 0 && _skoomaSpeedActors[i] == None
            emptySlot = i
        EndIf
        i += 1
    EndWhile

    If slot < 0 && clamped > 0.0
        If emptySlot >= 0
            slot = emptySlot
        Else
            slot = 0
            Actor evicted = _skoomaSpeedActors[0]
            Float evictedDelta = _skoomaSpeedDeltas[0]
            If evicted != None && evictedDelta != 0.0
                evicted.ModActorValue("SpeedMult", -evictedDelta)
                evicted.DamageActorValue("CarryWeight", 0.01)
                evicted.RestoreActorValue("CarryWeight", 0.01)
            EndIf
        EndIf
        _skoomaSpeedActors[slot] = akActor
        _skoomaSpeedDeltas[slot] = 0.0
    EndIf

    If slot >= 0
        Float oldDelta = _skoomaSpeedDeltas[slot]
        Float diff = clamped - oldDelta
        If diff != 0.0
            akActor.ModActorValue("SpeedMult", diff)
            akActor.DamageActorValue("CarryWeight", 0.01)
            akActor.RestoreActorValue("CarryWeight", 0.01)
        EndIf
        _skoomaSpeedDeltas[slot] = clamped
        If clamped == 0.0
            _skoomaSpeedActors[slot] = None
        EndIf
    EndIf

    If doReset
        Return "fx:reset"
    EndIf

    If idleName != "" && OActor.GetThreadID(akActor) < 0 && !akActor.IsInCombat() && !CHIM_API.IsAnimationBusy(akActor)
        Debug.SendAnimationEvent(akActor, idleName)
        Return "fx:idle=" + idleName + ",speed=+" + (clamped as Int)
    EndIf

    Return "fx:speed=+" + (clamped as Int)
EndFunction

; ============================================================
; OPTIONAL OCUM ASCENDED EVENT HANDLERS (v0.8.0)
; Never assigns or compares Actor[] with None (Caprica temp-pool safety).
; ============================================================

Function OnOCumShoot(String eventName, String strArg, Float numArg, Form sender)
    Actor orgasmer = sender as Actor
    If orgasmer == None
        Return
    EndIf

    Actor partner = FindFirstOtherActorInSlot(FindThreadSlot(0), orgasmer)
    EmitOCumEvent("shoot", orgasmer, partner, "", strArg, numArg)
EndFunction

Function OnOCumApplied(Form orgasmerForm, Form targetForm, Float amountMl, String area, String sceneId)
    Actor orgasmer = orgasmerForm as Actor
    Actor target = targetForm as Actor
    If orgasmer == None && target == None
        Return
    EndIf
    If orgasmer == None
        orgasmer = target
        target = None
    EndIf

    EmitOCumEvent("applied", orgasmer, target, area, sceneId, amountMl)
EndFunction

Actor Function FindFirstOtherActorInSlot(Int slot, Actor exclude)
    If slot < 0 || slot >= 8
        Return None
    EndIf
    Int base = slot * 5
    Int i = 0
    While i < 5
        Actor candidate = _threadActors[base + i]
        If candidate != None && candidate != exclude
            Return candidate
        EndIf
        i += 1
    EndWhile
    Return None
EndFunction

Function EmitOCumEvent(String kind, Actor orgasmer, Actor target, String area, String sceneId, Float amountMl)
    If orgasmer == None
        Return
    EndIf

    String orgName = orgasmer.GetDisplayName()
    String tgtName = ""
    Actor[] evActors = OActorUtil.ToArray(orgasmer)
    String[] evRoles = new String[1]
    evRoles[0] = "actor"
    If target != None && target != orgasmer
        tgtName = target.GetDisplayName()
        evActors = OActorUtil.ToArray(orgasmer, target)
        evRoles = new String[2]
        evRoles[0] = "actor"
        evRoles[1] = "partner"
    EndIf

    If evActors.Length != evRoles.Length || evActors.Length < 1
        Debug.Trace("[CHIM-SharmatOStim] Skipped ocum_event: actors=" + evActors.Length + " roles=" + evRoles.Length)
        Return
    EndIf

    String eventText = orgName + " finished"
    If area != ""
        eventText += " (" + area + ")"
    EndIf
    If tgtName != ""
        eventText += " with " + tgtName
    EndIf
    eventText += "."

    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"kind\":\"" + EscapeJson(kind)
    payloadJson += "\",\"area\":\"" + EscapeJson(area)
    payloadJson += "\",\"scene_id\":\"" + EscapeJson(sceneId)
    payloadJson += "\",\"amount_ml\":" + amountMl
    payloadJson += ",\"orgasmer_name\":\"" + EscapeJson(orgName)
    payloadJson += "\",\"target_name\":\"" + EscapeJson(tgtName) + "\"}"

    CHIM_API.SendContextEvent("plugin.sharmat-ostim.ocum_event", evActors, evRoles, payloadJson)
EndFunction

; ============================================================
; v1.0.0 LIVE EXCITEMENT SYNC, PULSE LOOP, NPC INVITES & SAP COLLAPSE
; ============================================================

Bool Function IsNpcOnlyRoster(Actor[] actors)
    Actor player = Game.GetPlayer()
    Int i = 0
    While i < actors.Length
        If actors[i] == player
            Return False
        EndIf
        i += 1
    EndWhile
    Return actors.Length > 0
EndFunction

Int Function ComputeAverageExcitement(Actor[] actors)
    If actors.Length < 1
        Return 0
    EndIf
    Float total = 0.0
    Int cnt = 0
    Int i = 0
    While i < actors.Length
        Actor a = actors[i]
        If a != None && OActor.IsInOStim(a)
            total += OActor.GetExcitement(a)
            cnt += 1
        EndIf
        i += 1
    EndWhile
    If cnt == 0
        Return 0
    EndIf
    Return (total / cnt) as Int
EndFunction

Function MarkThreadConsented(Int tid)
    EnsureArrays()
    Int slot = FindThreadSlot(tid)
    If slot >= 0
        _threadHotkeyOriginated[slot] = False
    EndIf
EndFunction

Function EmitModEvent(String eventName, String strArg, Float numArg)
    SendModEvent(eventName, strArg, numArg)
EndFunction

String Function ApplyExcitementSync(Actor akActor, Float targetArousal, Float mult)
    EnsureArrays()
    If akActor == None || akActor.IsDead()
        Return "skipped:invalid"
    EndIf

    Float clampedA = targetArousal
    If clampedA < 0.0
        clampedA = 0.0
    ElseIf clampedA > 100.0
        clampedA = 100.0
    EndIf

    Bool oslaSynced = False
    If Game.GetFormFromFile(0x806, "OSLAroused.esp") != None
        OSLArousedNative.SetArousal(akActor, clampedA)
        oslaSynced = True
    EndIf

    If OActor.IsInOStim(akActor)
        Float cur = OActor.GetExcitement(akActor)
        If cur < clampedA
            OActor.SetExcitement(akActor, clampedA)
        EndIf
        Float clampedM = mult
        If clampedM < 0.25
            clampedM = 0.25
        ElseIf clampedM > 3.0
            clampedM = 3.0
        EndIf
        StashExcitementMultiplier(akActor)
        OActor.SetExcitementMultiplier(akActor, clampedM)
        Return "exc:synced=" + (clampedA as Int) + ",mult=" + clampedM
    EndIf

    If oslaSynced
        Return "exc:osla=" + (clampedA as Int)
    EndIf
    Return "exc:cached=" + (clampedA as Int)
EndFunction

Function StashExcitementMultiplier(Actor akActor)
    Int emptySlot = -1
    Int i = 0
    While i < 8
        If _excActors[i] == akActor
            Return
        EndIf
        If emptySlot < 0 && _excActors[i] == None
            emptySlot = i
        EndIf
        i += 1
    EndWhile
    If emptySlot >= 0
        _excActors[emptySlot] = akActor
        _excOrigMults[emptySlot] = OActor.GetExcitementMultiplier(akActor)
    EndIf
EndFunction

Function RestoreExcitementMultiplier(Actor akActor)
    Int i = 0
    While i < 8
        If _excActors[i] == akActor
            OActor.SetExcitementMultiplier(akActor, _excOrigMults[i])
            _excActors[i] = None
            _excOrigMults[i] = 1.0
            Return
        EndIf
        i += 1
    EndWhile
EndFunction

Function StashSapCollapsed(Actor akActor)
    Int i = 0
    While i < 8
        If _sapCollapsedActors[i] == akActor
            Return
        EndIf
        If _sapCollapsedActors[i] == None
            _sapCollapsedActors[i] = akActor
            Return
        EndIf
        i += 1
    EndWhile
EndFunction

Function RemoveSapCollapsed(Actor akActor)
    Int i = 0
    While i < 8
        If _sapCollapsedActors[i] == akActor
            _sapCollapsedActors[i] = None
            Return
        EndIf
        i += 1
    EndWhile
EndFunction

Event OnUpdate()
    EnsureArrays()
    Int anyActive = 0
    Float now = Utility.GetCurrentRealTime()
    Int slot = 0
    While slot < 8
        If _threadActive[slot]
            Int tid = _threadIds[slot]
            If tid >= 0 && !OThread.IsRunning(tid)
                HandleThreadEnd(tid, "")
            Else
                anyActive += 1
                Actor[] clean = ReadSlotActors(slot)
                If clean.Length >= 1 && clean[0] != None
                    String sceneId = _threadScenes[slot]
                    If sceneId == ""
                        sceneId = OThread.GetScene(tid)
                    EndIf
                    String sceneName = SafeSceneName(sceneId)
                    Int excAvg = ComputeAverageExcitement(clean)
                    Int elapsed = 0
                    If _threadStartedAt[slot] > 0.0 && now >= _threadStartedAt[slot]
                        elapsed = (now - _threadStartedAt[slot]) as Int
                    EndIf
                    String npcOnlyJson = "false"
                    If IsNpcOnlyRoster(clean)
                        npcOnlyJson = "true"
                    EndIf
                    String[] roles = BuildParticipantRoles(clean.Length)
                    If clean.Length == roles.Length
                        String payloadJson = "{\"text\":\"Active OStim pulse (" + EscapeJson(sceneName) + ", excitement " + excAvg + "%).\""
                        payloadJson += ",\"thread_id\":" + tid
                        payloadJson += ",\"scene_id\":\"" + EscapeJson(sceneId)
                        payloadJson += "\",\"scene_name\":\"" + EscapeJson(sceneName)
                        payloadJson += "\",\"elapsed_sec\":" + elapsed
                        payloadJson += ",\"excitement_avg\":" + excAvg
                        payloadJson += ",\"npc_only\":" + npcOnlyJson
                        payloadJson += ",\"participants\":\"" + EscapeJson(TruncateText(BuildParticipantsCsv(clean), 400))
                        payloadJson += "\",\"mouth_busy_names\":\"" + EscapeJson(TruncateText(BuildMouthBusyCsv(clean, sceneId), 400)) + "\"}"
                        CHIM_API.SendContextEvent("plugin.sharmat-ostim.scene_pulse", clean, roles, payloadJson)
                    EndIf
                EndIf
            EndIf
        EndIf
        slot += 1
    EndWhile

    If anyActive > 0
        RegisterForSingleUpdate(15.0)
    EndIf
EndEvent

Function OnOStimNpcInvite(String eventName, String inviteData, Float threadIdF, Form sender)
    EnsureArrays()
    If inviteData == ""
        Return
    EndIf
    String[] parts = StringUtil.Split(inviteData, "^")
    If parts.Length < 2
        Return
    EndIf
    Actor domActor = CHIM_API.FindNearbyActor(parts[0], 1500.0)
    Actor subActor = CHIM_API.FindNearbyActor(parts[1], 1500.0)
    If domActor == None || subActor == None || domActor == subActor
        Return
    EndIf
    If CHIM_SharmatOStim.IsProtectedMinor(domActor) || CHIM_SharmatOStim.IsProtectedMinor(subActor)
        Return
    EndIf

    Actor[] evActors = OActorUtil.ToArray(domActor, subActor)
    String[] evRoles = new String[2]
    evRoles[0] = "initiator"
    evRoles[1] = "partner"
    String thirdName = ""
    If parts.Length >= 3 && parts[2] != ""
        Actor thirdActor = CHIM_API.FindNearbyActor(parts[2], 1500.0)
        If thirdActor != None && !CHIM_SharmatOStim.IsProtectedMinor(thirdActor) && thirdActor != domActor && thirdActor != subActor
            thirdName = thirdActor.GetDisplayName()
            evActors = OActorUtil.ToArray(domActor, subActor, thirdActor)
            evRoles = new String[3]
            evRoles[0] = "initiator"
            evRoles[1] = "partner"
            evRoles[2] = "third"
        EndIf
    EndIf

    Int tid = threadIdF as Int
    String eventText = domActor.GetDisplayName() + " invited " + subActor.GetDisplayName()
    If thirdName != ""
        eventText += " and " + thirdName
    EndIf
    eventText += " to an intimate moment."

    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"thread_id\":" + tid
    payloadJson += ",\"initiator\":\"" + EscapeJson(domActor.GetDisplayName())
    payloadJson += "\",\"partner\":\"" + EscapeJson(subActor.GetDisplayName())
    payloadJson += "\",\"third\":\"" + EscapeJson(thirdName) + "\"}"

    If evActors.Length == evRoles.Length && evActors.Length >= 2
        CHIM_API.SendContextEvent("plugin.sharmat-ostim.npc_invite", evActors, evRoles, payloadJson)
    EndIf

    If domActor != Game.GetPlayer() && !domActor.IsInCombat() && !CHIM_API.IsMouthBusy(domActor)
        String detailsJson = "{\"thread_id\":" + tid
        detailsJson += ",\"partner\":\"" + EscapeJson(subActor.GetDisplayName()) + "\"}"
        CHIM_API.RequestTurn(domActor, "plugin.sharmat-ostim.npc_invite", detailsJson, False)
    EndIf
EndFunction

; ============================================================
; v1.1.0 CBPC, DEVIOUS DEVICES (DDI) & ACHERON SOFT-HOOKS
; Zero JContainers dependency. Always uses OActorUtil.ToArray(...)
; and never assigns or compares arrays with None.
; ============================================================

Function OnCbpcCollision(String eventName, String nodeName, Float collisionDuration, Form actorForm)
    HandleCbpcContact(actorForm as Actor, nodeName, collisionDuration, False)
EndFunction

Function OnCbpcGenitalCollision(String eventName, String nodeName, Float collisionDuration, Form actorForm)
    HandleCbpcContact(actorForm as Actor, nodeName, collisionDuration, True)
EndFunction

Function HandleCbpcContact(Actor akActor, String nodeName, Float collisionDuration, Bool isGenital)
    EnsureArrays()
    If akActor == None || akActor == Game.GetPlayer() || akActor.IsDead() || akActor.IsInCombat()
        Return
    EndIf
    If CHIM_SharmatOStim.IsProtectedMinor(akActor) || OActor.IsInOStim(akActor)
        Return
    EndIf
    If !CHIM_API.GetPluginSettingBool("sharmat-ostim", "cbpc_enabled", True)
        Return
    EndIf

    Bool isVr = (Game.GetModByName("SkyrimVR.esm") != 255)
    If !isVr && !CHIM_API.GetPluginSettingBool("sharmat-ostim", "cbpc_flatscreen_allow", False)
        Return
    EndIf
    If !CanEmitCbpcContact(akActor)
        Return
    EndIf
    MarkCbpcContact(akActor)

    String zone = MapCbpcZone(nodeName, isGenital)
    String actionName = "touch"
    If collisionDuration >= 1.5
        actionName = "sustained_touch"
    ElseIf collisionDuration > 0.0 && collisionDuration <= 0.25 && (zone == "butt" || zone == "leg")
        actionName = "spank"
    EndIf

    String blockedBy = ""
    If Game.GetModByName("Devious Devices - Integration.esm") != 255
        zadLibs libs = Game.GetFormFromFile(0x00F624, "Devious Devices - Integration.esm") as zadLibs
        If libs != None
            If (zone == "vaginal" || zone == "penis" || zone == "anal") && akActor.WornHasKeyword(libs.zad_DeviousBelt)
                blockedBy = "belt"
            ElseIf zone == "breasts" && akActor.WornHasKeyword(libs.zad_DeviousBra)
                blockedBy = "bra"
            EndIf
        EndIf
    EndIf

    Actor[] evActors = OActorUtil.ToArray(akActor)
    String[] evRoles = new String[1]
    evRoles[0] = "actor"
    If evActors.Length != 1 || evActors[0] == None
        Return
    EndIf

    String genitalJson = "false"
    If isGenital
        genitalJson = "true"
    EndIf
    String evText = "Player made CBPC " + actionName + " contact on " + akActor.GetDisplayName() + "'s " + zone + "."
    String payloadJson = "{\"text\":\"" + EscapeJson(evText)
    payloadJson += "\",\"zone\":\"" + EscapeJson(zone)
    payloadJson += "\",\"action\":\"" + EscapeJson(actionName)
    payloadJson += "\",\"duration\":" + collisionDuration
    payloadJson += ",\"speed\":0.0"
    payloadJson += ",\"genital\":" + genitalJson
    payloadJson += ",\"blocked_by\":\"" + EscapeJson(blockedBy) + "\"}"

    CHIM_API.SendContextEvent("plugin.sharmat-ostim.cbpc_contact", evActors, evRoles, payloadJson)
EndFunction

String Function MapCbpcZone(String nodeName, Bool isGenital)
    String low = nodeName
    If StringUtil.Find(low, "Anus") >= 0 || StringUtil.Find(low, "Anal") >= 0
        Return "anal"
    EndIf
    If StringUtil.Find(low, "SOS") >= 0 || StringUtil.Find(low, "Penis") >= 0
        Return "penis"
    EndIf
    If StringUtil.Find(low, "Genital") >= 0 || StringUtil.Find(low, "Vagina") >= 0 || StringUtil.Find(low, "Labia") >= 0 || StringUtil.Find(low, "Clit") >= 0
        Return "vaginal"
    EndIf
    If isGenital
        Return "vaginal"
    EndIf
    If StringUtil.Find(low, "Breast") >= 0 || StringUtil.Find(low, "Boob") >= 0
        Return "breasts"
    EndIf
    If StringUtil.Find(low, "Butt") >= 0 || StringUtil.Find(low, "Rear") >= 0
        Return "butt"
    EndIf
    If StringUtil.Find(low, "Belly") >= 0 || StringUtil.Find(low, "Pelvis") >= 0
        Return "belly"
    EndIf
    If StringUtil.Find(low, "Head") >= 0 || StringUtil.Find(low, "Neck") >= 0
        Return "head"
    EndIf
    If StringUtil.Find(low, "Shoulder") >= 0
        Return "shoulder"
    EndIf
    If StringUtil.Find(low, "Thigh") >= 0 || StringUtil.Find(low, "Calf") >= 0
        Return "leg"
    EndIf
    If StringUtil.Find(low, "Hand") >= 0 || StringUtil.Find(low, "Forearm") >= 0
        Return "hand"
    EndIf
    Return "body"
EndFunction

Bool Function CanEmitCbpcContact(Actor akActor)
    Float now = Utility.GetCurrentRealTime()
    Int i = 0
    While i < 8
        If _cbpcActors[i] == akActor
            Return (now - _cbpcLastTimes[i]) >= 3.0
        EndIf
        i += 1
    EndWhile
    Return True
EndFunction

Function MarkCbpcContact(Actor akActor)
    Float now = Utility.GetCurrentRealTime()
    Int emptyIdx = -1
    Int i = 0
    While i < 8
        If _cbpcActors[i] == akActor
            _cbpcLastTimes[i] = now
            Return
        EndIf
        If emptyIdx < 0 && _cbpcActors[i] == None
            emptyIdx = i
        EndIf
        i += 1
    EndWhile
    If emptyIdx >= 0
        _cbpcActors[emptyIdx] = akActor
        _cbpcLastTimes[emptyIdx] = now
    Else
        _cbpcActors[0] = akActor
        _cbpcLastTimes[0] = now
    EndIf
EndFunction

Function OnDdiDeviceEquipped(Form inventoryDevice, Form deviceKeyword, Form akActorForm)
    HandleDdiChanged(akActorForm as Actor, "equipped", inventoryDevice)
EndFunction

Function OnDdiDeviceRemoved(Form inventoryDevice, Form deviceKeyword, Form akActorForm)
    HandleDdiChanged(akActorForm as Actor, "removed", inventoryDevice)
EndFunction

Function HandleDdiChanged(Actor akActor, String eventKind, Form inventoryDevice)
    EnsureArrays()
    If akActor == None || CHIM_SharmatOStim.IsProtectedMinor(akActor)
        Return
    EndIf
    If !CHIM_API.GetPluginSettingBool("sharmat-ostim", "ddi_enabled", True)
        Return
    EndIf
    If Game.GetModByName("Devious Devices - Integration.esm") == 255
        Return
    EndIf
    zadLibs libs = Game.GetFormFromFile(0x00F624, "Devious Devices - Integration.esm") as zadLibs
    If libs == None
        Return
    EndIf

    String csv = ""
    Bool isGagged = False
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousBelt, "belt")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousBra, "bra")
    If akActor.WornHasKeyword(libs.zad_DeviousGag)
        csv = AppendCsvToken(csv, "gag")
        isGagged = True
    EndIf
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousCollar, "collar")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousArmbinder, "armbinder")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousYoke, "yoke")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousElbowTie, "elbowtie")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousStraitJacket, "straitjacket")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousBlindfold, "blindfold")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousHobbleSkirt, "hobbleskirt")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousArmCuffs, "armcuffs")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousLegCuffs, "legcuffs")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousAnkleShackles, "ankleshackles")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousPlugVaginal, "plugvaginal")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousPlugAnal, "pluganal")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousClamps, "clamps")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousCorset, "corset")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousHood, "hood")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousHarness, "harness")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousGloves, "gloves")
    csv = AppendDdiFlag(csv, akActor, libs.zad_DeviousSuit, "suit")

    If akActor != Game.GetPlayer() && CHIM_API.GetPluginSettingBool("sharmat-ostim", "ddi_gag_mouth_busy", True)
        If !OActor.IsInOStim(akActor)
            CHIM_API.SetMouthBusy(akActor, isGagged)
        EndIf
        If isGagged
            StashDdiGagActor(akActor)
        Else
            RemoveDdiGagActor(akActor)
        EndIf
    EndIf

    If csv == ""
        CHIM_API.ClearActorState(akActor, "sharmat-ostim.ddi_devices")
    Else
        CHIM_API.SetActorState(akActor, "sharmat-ostim.ddi_devices", TruncateText("wearing: " + csv, 158), 0)
    EndIf

    String devName = "device"
    If inventoryDevice != None && inventoryDevice.GetName() != ""
        devName = TruncateText(inventoryDevice.GetName(), 80)
    EndIf

    Actor[] evActors = OActorUtil.ToArray(akActor)
    String[] evRoles = new String[1]
    evRoles[0] = "actor"
    If evActors.Length != 1 || evActors[0] == None
        Return
    EndIf

    String gaggedJson = "false"
    If isGagged
        gaggedJson = "true"
    EndIf
    String evText = akActor.GetDisplayName() + " " + eventKind + " " + devName + "."
    String payloadJson = "{\"text\":\"" + EscapeJson(evText)
    payloadJson += "\",\"devices\":\"" + EscapeJson(TruncateText(csv, 320))
    payloadJson += "\",\"event_kind\":\"" + EscapeJson(eventKind)
    payloadJson += "\",\"device_name\":\"" + EscapeJson(devName)
    payloadJson += "\",\"gagged\":" + gaggedJson + "}"

    CHIM_API.SendContextEvent("plugin.sharmat-ostim.ddi_devices", evActors, evRoles, payloadJson)
EndFunction

String Function AppendDdiFlag(String csv, Actor akActor, Keyword kw, String slug)
    If kw != None && akActor.WornHasKeyword(kw)
        Return AppendCsvToken(csv, slug)
    EndIf
    Return csv
EndFunction

String Function AppendCsvToken(String csv, String token)
    If csv == ""
        Return token
    EndIf
    Return csv + "," + token
EndFunction

Function StashDdiGagActor(Actor akActor)
    Int i = 0
    While i < 8
        If _ddiGagActors[i] == akActor
            Return
        EndIf
        If _ddiGagActors[i] == None
            _ddiGagActors[i] = akActor
            Return
        EndIf
        i += 1
    EndWhile
EndFunction

Function RemoveDdiGagActor(Actor akActor)
    Int i = 0
    While i < 8
        If _ddiGagActors[i] == akActor
            _ddiGagActors[i] = None
            Return
        EndIf
        i += 1
    EndWhile
EndFunction

Function OnActorDefeated(Actor akVictim)
    EnsureArrays()
    If akVictim == None || akVictim == Game.GetPlayer() || akVictim.IsDead()
        Return
    EndIf
    If CHIM_SharmatOStim.IsProtectedMinor(akVictim)
        Return
    EndIf
    If !CHIM_API.GetPluginSettingBool("sharmat-ostim", "acheron_enabled", True)
        Return
    EndIf

    ActorBase base = akVictim.GetActorBase()
    If base == None || !base.IsUnique()
        Return
    EndIf

    Bool autoBind = CHIM_API.GetPluginSettingBool("sharmat-ostim", "acheron_auto_bind", False)
    String autoBindJson = "false"
    If autoBind
        autoBindJson = "true"
    EndIf

    Actor[] evActors = OActorUtil.ToArray(akVictim)
    String[] evRoles = new String[1]
    evRoles[0] = "actor"
    If evActors.Length != 1 || evActors[0] == None
        Return
    EndIf

    String evText = akVictim.GetDisplayName() + " was defeated via Acheron."
    String payloadJson = "{\"text\":\"" + EscapeJson(evText)
    payloadJson += "\",\"defeat_type\":\"combat_defeat\""
    payloadJson += ",\"auto_bound\":" + autoBindJson + "}"

    CHIM_API.SendContextEvent("plugin.sharmat-ostim.acheron_defeat", evActors, evRoles, payloadJson)
EndFunction
