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
Actor[] _threadActors

; --- Fixed-size manual undress tracking (8 actors x 16 armor slots = 128) ---
Actor[] _undressActors
Armor[] _undressItems

; --- Orgasm turn cooldown tracking (8 actors) ---
Actor[] _orgasmActors
Float[] _orgasmLastTimes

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

    ; Safe mid-save upgrade guard when loading a v0.1.0 save onto v0.1.1.
    If _threadStartEmitted.Length != 8
        _threadStartEmitted = new Bool[8]
        Int k = 0
        While k < 8
            _threadStartEmitted[k] = False
            k += 1
        EndWhile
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

    RegisterForModEvent("ostim_start", "OnOStimPlayerStart")
    RegisterForModEvent("ostim_thread_start", "OnOStimThreadStart")
    RegisterForModEvent("ostim_thread_scenechanged", "OnOStimThreadSceneChanged")
    RegisterForModEvent("ostim_scenechanged", "OnOStimPlayerSceneChanged")
    RegisterForModEvent("ostim_actor_orgasm", "OnOStimActorOrgasm")
    RegisterForModEvent("ostim_thread_end", "OnOStimThreadEnd")
    RegisterForModEvent("ostim_end", "OnOStimPlayerEnd")
    RegisterForModEvent("CHIM_Confirmed", "OnChimConfirmed")

    Debug.Trace("[CHIM-SharmatOStim] Mod events registered.")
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
        _orgasmActors[i] = None
        _orgasmLastTimes[i] = 0.0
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

    CHIM_API.ClearActorStateForAll("sharmat-ostim.in_scene")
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
    StashActorsInSlot(slot, clean)
    ApplySceneLocks(clean, sceneId)

    If !_threadStartEmitted[slot]
        _threadStartEmitted[slot] = True
        _threadLastChangeSent[slot] = Utility.GetCurrentRealTime()
        EmitSceneStarted(tid, clean, sceneId)
    EndIf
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
    If !_threadActive[slot] || _threadIds[slot] != tid
        _threadStartEmitted[slot] = False
    EndIf

    String sceneId = ResolveSceneId(jsonStr, tid)
    If sceneId == "" && _threadIds[slot] == tid
        sceneId = _threadScenes[slot]
    EndIf

    Actor[] clean = CompactActors(actors, 5)
    _threadActive[slot] = True
    _threadIds[slot] = tid
    _threadScenes[slot] = sceneId
    StashActorsInSlot(slot, clean)
    ApplySceneLocks(clean, sceneId)

    If !_threadStartEmitted[slot]
        _threadStartEmitted[slot] = True
        _threadLastChangeSent[slot] = Utility.GetCurrentRealTime()
        EmitSceneStarted(tid, clean, sceneId)
    EndIf
EndFunction

Function ApplySceneLocks(Actor[] clean, String sceneId)
    String sceneName = SafeSceneName(sceneId)
    String summary = BuildStateSummary(sceneName, clean)
    Int i = 0
    While i < clean.Length
        Actor a = clean[i]
        If a != Game.GetPlayer()
            CHIM_API.SetAnimationBusy(a, True)
            CHIM_API.SetMouthBusy(a, IsActorMouthBusyInScene(a, sceneId, i))
        EndIf
        CHIM_API.SetActorState(a, "sharmat-ostim.in_scene", summary, 0)
        i += 1
    EndWhile
EndFunction

Function EmitSceneStarted(Int tid, Actor[] clean, String sceneId)
    String sceneName = SafeSceneName(sceneId)
    String tagsCsv = SafeSceneTagsCsv(sceneId)
    String[] roles = BuildParticipantRoles(clean.Length)
    If clean.Length != roles.Length || clean.Length < 1
        Debug.Trace("[CHIM-SharmatOStim] Skipped scene_started: actors=" + clean.Length + " roles=" + roles.Length)
        Return
    EndIf

    String participantsJson = BuildStringArrayJson(clean)
    String mouthBusyJson = BuildMouthBusyArrayJson(clean, sceneId)
    String eventText = BuildParticipantsText(clean) + " began an OStim scene: " + sceneName + "."
    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"thread_id\":" + tid
    payloadJson += ",\"scene_id\":\"" + EscapeJson(sceneId)
    payloadJson += "\",\"scene_name\":\"" + EscapeJson(sceneName)
    payloadJson += "\",\"act_summary\":\"" + EscapeJson(TruncateText(tagsCsv, 180))
    payloadJson += "\",\"participants\":" + participantsJson
    payloadJson += ",\"mouth_busy_names\":" + mouthBusyJson + "}"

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
        EmitSceneStarted(tid, clean, sceneId)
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
    If clean.Length != roles.Length || clean.Length < 1
        Debug.Trace("[CHIM-SharmatOStim] Skipped scene_changed: actors=" + clean.Length + " roles=" + roles.Length)
        Return
    EndIf

    String eventText = BuildParticipantsText(clean) + " shifted the OStim scene to: " + sceneName + "."
    String payloadJson = "{\"text\":\"" + EscapeJson(eventText)
    payloadJson += "\",\"thread_id\":" + tid
    payloadJson += ",\"scene_id\":\"" + EscapeJson(sceneId)
    payloadJson += "\",\"scene_name\":\"" + EscapeJson(sceneName)
    payloadJson += "\",\"tags\":\"" + EscapeJson(TruncateText(tagsCsv, 180))
    payloadJson += "\",\"participants\":" + BuildStringArrayJson(clean)
    payloadJson += ",\"mouth_busy_names\":" + BuildMouthBusyArrayJson(clean, sceneId) + "}"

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
            String detailsJson = "{\"thread_id\":" + tid
            detailsJson += ",\"scene_id\":\"" + EscapeJson(sceneId)
            detailsJson += "\",\"scene_name\":\"" + EscapeJson(sceneName)
            detailsJson += "\",\"partner\":\"" + EscapeJson(partnerName) + "\"}"
            CHIM_API.RequestTurn(orgasmer, "plugin.sharmat-ostim.actor_orgasm", detailsJson, False)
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
    ; Avoid duplicate scene_ended events when both ostim_end and ostim_thread_end fire for thread 0.
    If slot >= 0 && !_threadActive[slot]
        Return
    EndIf

    Actor[] actors = ResolveActors(jsonStr, tid)
    String sceneId = ResolveSceneId(jsonStr, tid)
    If sceneId == "" && slot >= 0
        sceneId = _threadScenes[slot]
    EndIf
    String sceneName = SafeSceneName(sceneId)

    If slot >= 0
        _threadActive[slot] = False
        _threadStartEmitted[slot] = False
        _threadIds[slot] = -1
        _threadScenes[slot] = ""
        _threadLastChangeSent[slot] = 0.0
        ClearSlotActors(slot)
    EndIf

    If CountValidActors(actors) < 1
        Return
    EndIf

    Actor[] clean = CompactActors(actors, 5)
    Int i = 0
    While i < clean.Length
        Actor a = clean[i]
        If a != Game.GetPlayer()
            CHIM_API.SetMouthBusy(a, False)
            CHIM_API.SetAnimationBusy(a, False)
        EndIf
        CHIM_API.ClearActorState(a, "sharmat-ostim.in_scene")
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
    Int count = 0
    Int i = 0
    While i < 5
        If _threadActors[baseIdx + i] != None
            count += 1
        EndIf
        i += 1
    EndWhile
    If count == 0
        Return OActorUtil.EmptyArray()
    EndIf
    Actor[] out = OActorUtil.CreateArray(count)
    Int dst = 0
    i = 0
    While i < 5
        If _threadActors[baseIdx + i] != None
            out[dst] = _threadActors[baseIdx + i]
            dst += 1
        EndIf
        i += 1
    EndWhile
    Return out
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

Int Function CountValidActors(Actor[] actors)
    Int n = 0
    Int i = 0
    While i < actors.Length
        If actors[i] != None
            n += 1
        EndIf
        i += 1
    EndWhile
    Return n
EndFunction

Actor[] Function CompactActors(Actor[] actors, Int maxCount)
    Int count = 0
    Int i = 0
    While i < actors.Length && count < maxCount
        If actors[i] != None
            count += 1
        EndIf
        i += 1
    EndWhile
    Actor[] out = OActorUtil.CreateArray(count)
    Int dst = 0
    i = 0
    While i < actors.Length && dst < count
        If actors[i] != None
            out[dst] = actors[i]
            dst += 1
        EndIf
        i += 1
    EndWhile
    Return out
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

String Function BuildStringArrayJson(Actor[] actors)
    String json = "["
    Int i = 0
    While i < actors.Length
        If i > 0
            json += ","
        EndIf
        json += "\"" + EscapeJson(actors[i].GetDisplayName()) + "\""
        i += 1
    EndWhile
    Return json + "]"
EndFunction

String Function BuildMouthBusyArrayJson(Actor[] actors, String sceneId)
    String json = "["
    Bool first = True
    Int i = 0
    While i < actors.Length
        If actors[i] != Game.GetPlayer() && IsActorMouthBusyInScene(actors[i], sceneId, i)
            If !first
                json += ","
            EndIf
            json += "\"" + EscapeJson(actors[i].GetDisplayName()) + "\""
            first = False
        EndIf
        i += 1
    EndWhile
    Return json + "]"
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
