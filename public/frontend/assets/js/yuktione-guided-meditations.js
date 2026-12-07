{
const $=id=>document.getElementById(id);const app=$('ykMedApp'),cloud=app.dataset.cloud==='1',csrf=document.querySelector('meta[name=csrf-token]').content;let serverEntries=JSON.parse($('ykMedHistory').textContent);
/* ---------------- text ---------------- */
const T={en:{app:'Guided meditations',hist:'History',heroT:'Breathe, listen, feel better',heroP:'Short guided meditations with voice and soft music. Pick what you feel.',disc:'For general wellbeing, not medical treatment. Stop anytime.',back:'Back',disc2:'Use headphones for the best experience. Stop anytime if you feel uncomfortable.',well:'Thank you. Namaste 🙏',bye:'Have a great day.',byeN:'Sleep well.',jt:'Write it down',jp:'Or write a few words…',g:['Good morning','Good afternoon','Good evening','Good night'],rec:'Suggested for now',start:'Start',remind:'Daily reminder',addCal:'Add to calendar',remindP:'Remind me every day at',better:'You felt better after {a} of {b} sessions',mile:'{n}-day streak! Keep going',icsT:'Time for your daily calm',icsD:'Take a few minutes for yourself.',remOk:'Open the file to add the reminder',feel:'How do you feel now?',save:'Save',another:'Another meditation',talk:'Want to talk to someone?',talk2:'Book a session with a YuktiOne expert.',book:'Book a session',journey:'Your calm journey',saved:'This history is saved on this device. Sign in to save future sessions to your account.',savedCloud:'Your sessions are saved to your account.',sync:'Sign in to save sessions',saveError:'We could not save this session. Please try again.',deleteError:'We could not delete this session. Please try again.',streak:'day streak',sess:'sessions',mins:'minutes of calm',empty:'No sessions yet. Your first one is just a few minutes away.',del:'Delete',keep:'Keep',ok:'Saved',noteP:'A private note, if you like',in:'BREATHE IN',out:'BREATHE OUT',min:'min',noVoice:'No Hindi voice on this device. Follow the subtitles, the music will keep playing.',noTTS:'Voice is not available on this device. Follow the subtitles.',scale:['Worse','A bit low','Same','Better','Much calmer']},
hi:{app:'गाइडेड मेडिटेशन',hist:'इतिहास',heroT:'साँस लें, सुनें, बेहतर महसूस करें',heroP:'आवाज़ और हल्के संगीत के साथ छोटे गाइडेड मेडिटेशन। जैसा महसूस कर रहे हैं, वैसा चुनें।',disc:'यह सामान्य सेहत के लिए है, इलाज नहीं। कभी भी रोक सकते हैं।',back:'वापस',disc2:'बेहतर अनुभव के लिए हेडफ़ोन लगाएँ। असहज लगे तो कभी भी रोक दें।',well:'धन्यवाद। नमस्ते 🙏',bye:'आपका दिन शुभ हो।',byeN:'चैन से सोइए।',jt:'मन की बात लिखें',jp:'या कुछ शब्द लिखें…',g:['सुप्रभात','नमस्ते','शुभ संध्या','शुभ रात्रि'],rec:'अभी के लिए सुझाव',start:'शुरू करें',remind:'रोज़ याद दिलाएँ',addCal:'कैलेंडर में जोड़ें',remindP:'मुझे रोज़ याद दिलाएँ',better:'{b} में से {a} सेशन के बाद आप बेहतर महसूस कर रहे थे',mile:'{n} दिन लगातार! ऐसे ही चलते रहिए',icsT:'आपकी रोज़ की शांति का समय',icsD:'कुछ मिनट अपने लिए निकालिए।',remOk:'रिमाइंडर जोड़ने के लिए फ़ाइल खोलें',feel:'अब आप कैसा महसूस कर रहे हैं?',save:'सेव करें',another:'एक और मेडिटेशन',talk:'किसी से बात करना चाहते हैं?',talk2:'YuktiOne विशेषज्ञ के साथ सेशन बुक करें।',book:'सेशन बुक करें',journey:'आपकी शांति यात्रा',saved:'यह इतिहास इसी डिवाइस पर सेव है। आगे के सेशन अकाउंट में सेव करने के लिए साइन इन करें।',savedCloud:'आपके सेशन अकाउंट में सेव हैं।',sync:'सेशन सेव करने के लिए साइन इन करें',saveError:'सेशन सेव नहीं हो सका। कृपया फिर कोशिश करें।',deleteError:'सेशन हटाया नहीं जा सका। कृपया फिर कोशिश करें।',streak:'दिन लगातार',sess:'सेशन',mins:'मिनट शांति',empty:'अभी कोई सेशन नहीं। पहला सेशन बस कुछ मिनट दूर है।',del:'हटाएँ',keep:'रहने दें',ok:'सेव हो गया',noteP:'चाहें तो एक निजी नोट लिखें',in:'साँस अंदर',out:'साँस बाहर',min:'मिनट',noVoice:'इस डिवाइस में हिंदी आवाज़ नहीं है। सबटाइटल के साथ चलिए, संगीत चलता रहेगा।',noTTS:'इस डिवाइस पर आवाज़ उपलब्ध नहीं है। सबटाइटल के साथ चलिए।',scale:['बुरा','थोड़ा उदास','पहले जैसा','बेहतर','बहुत शांत']}};
/* ---------------- meditations: [english, hindi, pause seconds after] ---------------- */
const M=[
{id:'stress',sc:'dusk',fig:'sit',tag:['Stressed','तनाव'],t:['Let go of stress','तनाव को छोड़ें'],d:['Slow breathing to release tension','साँसों से तनाव को ढीला करें'],L:[
['Welcome. Let\u2019s take a few minutes to let go of stress.','स्वागत है। आइए कुछ मिनट तनाव को छोड़ने के लिए निकालें।',3],
['Find a comfortable position, and let your shoulders drop.','आराम से बैठ जाइए, और अपने कंधों को ढीला छोड़ दीजिए।',3],
['Gently close your eyes, or rest your gaze on the floor.','धीरे से आँखें बंद कीजिए, या नज़र नीचे ज़मीन पर टिका लीजिए।',3],
['Take a slow breath in through your nose.','नाक से धीरे-धीरे साँस अंदर लीजिए।',4],
['And breathe out slowly, a little longer than the in-breath.','और धीरे-धीरे साँस बाहर छोड़िए, अंदर लेने से थोड़ा लंबा।',5],
['Again. Breathe in, and feel your chest and belly rise.','फिर से। साँस अंदर लीजिए, और सीने और पेट को फूलते हुए महसूस कीजिए।',4],
['Breathe out, and let your body soften.','साँस बाहर छोड़िए, और शरीर को ढीला होने दीजिए।',5],
['Notice where you are holding tension. Maybe your jaw, your shoulders, or your hands.','देखिए, तनाव कहाँ है। शायद जबड़े में, कंधों में, या हाथों में।',4],
['With your next out-breath, let that place relax, just a little.','अगली साँस छोड़ते हुए उस जगह को थोड़ा-सा ढीला छोड़ दीजिए।',5],
['You don\u2019t have to solve anything right now. This moment is only for breathing.','अभी कुछ भी सुलझाने की ज़रूरत नहीं है। यह पल सिर्फ़ साँस लेने के लिए है।',5],
['Breathe in calm.','साँस के साथ शांति अंदर लीजिए।',4],
['Breathe out stress.','साँस के साथ तनाव बाहर छोड़िए।',5],
['Keep breathing at your own gentle pace.','अपनी ही आरामदायक गति से साँस लेते रहिए।',8],
['If thoughts come, that\u2019s okay. Notice them, and come back to your breath.','अगर विचार आएँ, तो कोई बात नहीं। उन्हें देखिए, और फिर साँस पर लौट आइए।',6],
['Feel your feet on the ground. You are safe, and you are here.','अपने पैरों को ज़मीन पर महसूस कीजिए। आप सुरक्षित हैं, और आप यहीं हैं।',5],
['Take one last deep breath in.','एक आख़िरी गहरी साँस अंदर लीजिए।',4],
['And let it go.','और छोड़ दीजिए।',4],
['When you are ready, slowly open your eyes. Carry this calm with you.','जब आप तैयार हों, धीरे से आँखें खोलिए। इस शांति को अपने साथ रखिए।',2]]},
{id:'focus',sc:'sunrise',fig:'sit',tag:['Can\u2019t focus','ध्यान नहीं लग रहा'],t:['A clear, focused mind','साफ़ और एकाग्र मन'],d:['Count the breath and reset attention','साँसें गिनें और ध्यान वापस लाएँ'],L:[
['Welcome. Let\u2019s clear your mind and bring back your focus.','स्वागत है। आइए मन को साफ़ करें और ध्यान को वापस लाएँ।',3],
['Sit upright, with your feet flat on the floor.','सीधे बैठिए, और दोनों पैर ज़मीन पर टिका लीजिए।',3],
['Rest your hands on your lap, and let your eyes close or soften.','हाथों को गोद में रखिए, और आँखें बंद कर लीजिए या नज़र नरम कर लीजिए।',3],
['Take a deep breath in, and breathe out completely.','एक गहरी साँस अंदर लीजिए, और पूरी तरह बाहर छोड़िए।',5],
['Now let your breathing find its natural rhythm.','अब साँस को अपनी स्वाभाविक लय में चलने दीजिए।',4],
['We will count the breath. Breathe in, and count one.','अब हम साँसें गिनेंगे। साँस अंदर, और गिनिए एक।',4],
['Breathe out, and count two.','साँस बाहर, और गिनिए दो।',4],
['Breathe in, three. Breathe out, four.','साँस अंदर, तीन। साँस बाहर, चार।',6],
['Keep counting, up to ten, and then start again at one.','दस तक गिनते रहिए, फिर दोबारा एक से शुरू कीजिए।',10],
['If you lose count, simply smile and begin again. That is the practice.','अगर गिनती भूल जाएँ, तो बस मुस्कुराइए और फिर से शुरू कीजिए। यही अभ्यास है।',8],
['Notice how the mind settles, a little more with each breath.','देखिए, हर साँस के साथ मन थोड़ा और शांत हो रहा है।',8],
['Now let go of counting. Just feel the air moving in and out.','अब गिनती छोड़ दीजिए। बस हवा को अंदर-बाहर आते-जाते महसूस कीजिए।',6],
['Think of the one thing that matters most right now.','सोचिए, अभी सबसे ज़रूरी काम कौन-सा है।',5],
['See yourself doing it calmly, one step at a time.','ख़ुद को उसे शांति से, एक-एक कदम करते हुए देखिए।',6],
['Take one more deep breath in.','एक और गहरी साँस अंदर लीजिए।',4],
['And breathe out.','और बाहर छोड़िए।',3],
['Open your eyes. You are ready to begin, with a clear mind.','आँखें खोलिए। अब आप साफ़ मन से शुरुआत करने के लिए तैयार हैं।',2]]},
{id:'sleep',sc:'night',fig:'lie',tag:['Can\u2019t sleep','नींद नहीं आ रही'],t:['Drift into sleep','चैन की नींद'],d:['Relax the body and let the day go','शरीर को ढीला करें, दिन को जाने दें'],L:[
['Welcome. It\u2019s time to let the day go, and rest.','स्वागत है। अब दिन को जाने देने और आराम करने का समय है।',3],
['Lie down comfortably, and let the bed hold your whole weight.','आराम से लेट जाइए, और अपना पूरा भार बिस्तर पर छोड़ दीजिए।',4],
['Let your eyes close.','आँखें बंद कर लीजिए।',3],
['Breathe in slowly, and breathe out even more slowly.','धीरे-धीरे साँस अंदर लीजिए, और उससे भी धीरे साँस बाहर छोड़िए।',6],
['With every out-breath, feel yourself sinking a little deeper.','हर साँस छोड़ते हुए महसूस कीजिए कि आप थोड़ा और गहराई में जा रहे हैं।',6],
['Relax your forehead. Let it become smooth.','माथे को ढीला छोड़िए। उसे बिल्कुल शांत होने दीजिए।',5],
['Relax your eyes, your cheeks, and your jaw.','आँखों, गालों और जबड़े को ढीला छोड़िए।',5],
['Let your shoulders melt down, away from your ears.','कंधों को नीचे की ओर ढलने दीजिए।',5],
['Your arms feel heavy and warm. Your hands are still.','बाँहें भारी और गर्म महसूस हो रही हैं। हाथ बिल्कुल स्थिर हैं।',6],
['Your chest rises and falls, slowly and softly.','सीना धीरे-धीरे, नरमी से ऊपर-नीचे हो रहा है।',6],
['Let your belly be soft.','पेट को नरम रहने दीजिए।',5],
['Your legs feel heavy. Your feet are relaxed.','पैर भारी महसूस हो रहे हैं। पंजे शांत हैं।',6],
['There is nothing more to do today. Everything can wait until tomorrow.','आज के लिए अब कुछ करने को नहीं बचा। सब कुछ कल तक इंतज़ार कर सकता है।',6],
['If a thought comes, let it float away like a cloud in the night sky.','अगर कोई विचार आए, तो उसे रात के आसमान में बादल की तरह तैर जाने दीजिए।',8],
['Breathe in, peace.','साँस अंदर, शांति।',5],
['Breathe out, rest.','साँस बाहर, आराम।',8],
['Let yourself drift, gently, into sleep.','अब धीरे-धीरे नींद में खो जाइए।',10]]},
{id:'restless',sc:'rain',fig:'sit',tag:['Restless','बेचैनी'],t:['Feel grounded','स्थिर और शांत'],d:['Use your senses to come back to now','इंद्रियों से इस पल में लौटें'],L:[
['Welcome. Let\u2019s slow down, and come back to the present moment.','स्वागत है। आइए थोड़ा धीमे हों, और इस पल में वापस आएँ।',3],
['Sit or stand comfortably, and feel your feet on the ground.','आराम से बैठिए या खड़े होइए, और पैरों को ज़मीन पर महसूस कीजिए।',4],
['Take a slow breath in, and a long breath out.','धीरे से साँस अंदर लीजिए, और लंबी साँस बाहर छोड़िए।',5],
['Now, look around you, and notice five things you can see.','अब अपने आसपास देखिए, और पाँच चीज़ें देखिए जो आपको दिख रही हैं।',8],
['Notice four things you can feel. Your clothes, the chair, the air on your skin.','चार चीज़ें महसूस कीजिए। अपने कपड़े, कुर्सी, त्वचा पर हवा।',8],
['Listen carefully, and notice three sounds, near or far.','ध्यान से सुनिए, और तीन आवाज़ें पहचानिए, पास की या दूर की।',8],
['Notice two things you can smell.','दो चीज़ें पहचानिए जिनकी ख़ुशबू आ रही है।',6],
['And notice one thing you can taste.','और एक चीज़ जिसका स्वाद आप महसूस कर सकते हैं।',5],
['Breathe in slowly.','धीरे से साँस अंदर लीजिए।',4],
['And breathe out.','और बाहर छोड़िए।',4],
['Feel how heavy and steady your body is.','महसूस कीजिए कि आपका शरीर कितना भारी और स्थिर है।',5],
['Your mind may still move quickly. That\u2019s okay. Your body is calm, and here.','मन अभी भी तेज़ चल सकता है। कोई बात नहीं। शरीर शांत है, और यहीं है।',6],
['With each breath, let the restless energy settle, like dust settling in still water.','हर साँस के साथ बेचैनी को बैठने दीजिए, जैसे शांत पानी में धूल नीचे बैठ जाती है।',8],
['You are here. You are safe. This moment is enough.','आप यहीं हैं। आप सुरक्षित हैं। यह पल काफ़ी है।',5],
['Take one more deep breath.','एक और गहरी साँस लीजिए।',4],
['And gently return.','और धीरे से लौट आइए।',2]]},
{id:'low',sc:'warm',fig:'sit',tag:['Feeling low','मन उदास'],t:['Be kind to yourself','ख़ुद से प्यार'],d:['Warmth and kindness for heavy days','भारी दिनों के लिए अपनापन और सुकून'],L:[
['Welcome. Whatever you are feeling right now, it\u2019s okay to feel it.','स्वागत है। अभी आप जो भी महसूस कर रहे हैं, उसे महसूस करना ठीक है।',3],
['Sit comfortably, and if it feels right, place a hand on your heart.','आराम से बैठिए, और अगर अच्छा लगे तो एक हाथ अपने दिल पर रखिए।',4],
['Feel the warmth of your hand, and the gentle beat beneath it.','हाथ की गर्माहट और उसके नीचे धड़कन को महसूस कीजिए।',5],
['Take a slow breath in.','धीरे से साँस अंदर लीजिए।',4],
['And a slow breath out.','और धीरे से बाहर छोड़िए।',4],
['Notice what feels heavy today, without trying to change it.','देखिए, आज क्या भारी लग रहा है, उसे बदलने की कोशिश किए बिना।',5],
['Remind yourself: everyone has difficult days. You are not alone.','ख़ुद को याद दिलाइए: हर किसी के मुश्किल दिन आते हैं। आप अकेले नहीं हैं।',5],
['Now, say quietly to yourself: may I be kind to myself.','अब मन ही मन कहिए: मैं ख़ुद के प्रति दयालु रहूँ।',6],
['May I accept myself, just as I am.','मैं ख़ुद को वैसे ही स्वीकार करूँ, जैसा मैं हूँ।',6],
['May I give myself what I need today.','मैं आज ख़ुद को वह दूँ, जिसकी मुझे ज़रूरत है।',6],
['Think of someone who cares about you, and imagine them smiling at you.','किसी ऐसे व्यक्ति के बारे में सोचिए जो आपकी परवाह करता है, और उसे अपनी ओर मुस्कुराते हुए देखिए।',8],
['Let their kindness reach you, like warm sunlight.','उनकी दयालुता को गुनगुनी धूप की तरह अपने तक पहुँचने दीजिए।',6],
['Breathe in warmth.','साँस के साथ गर्माहट अंदर।',4],
['Breathe out heaviness.','साँस के साथ भारीपन बाहर।',6],
['Think of one small thing that comforted you recently. A cup of tea, a song, a kind word.','किसी छोटी-सी चीज़ के बारे में सोचिए जिसने हाल में आपको सुकून दिया। एक कप चाय, कोई गाना, कोई प्यार भरा शब्द।',8],
['Hold on to that feeling for a moment.','उस एहसास को एक पल के लिए थामे रखिए।',5],
['Take one more gentle breath.','एक और नरम साँस लीजिए।',4],
['When you are ready, open your eyes. Be gentle with yourself today.','जब आप तैयार हों, आँखें खोलिए। आज ख़ुद के साथ नरमी से पेश आइए।',2]]},
{id:'pause',sc:'leaves',fig:'sit',tag:['Just a pause','बस एक विराम'],t:['A mindful pause','एक शांत विराम'],d:['A short reset for a busy day','व्यस्त दिन में छोटा-सा ठहराव'],L:[
['Welcome. Let\u2019s take a short pause, just for you.','स्वागत है। आइए सिर्फ़ अपने लिए एक छोटा-सा विराम लें।',3],
['Stop what you are doing, and sit comfortably.','जो कर रहे हैं, उसे रोकिए, और आराम से बैठ जाइए।',3],
['Take a deep breath in.','एक गहरी साँस अंदर लीजिए।',4],
['And let it all out.','और सब बाहर छोड़ दीजिए।',4],
['Notice your body. How does it feel right now?','अपने शरीर पर ध्यान दीजिए। अभी यह कैसा महसूस कर रहा है?',5],
['Notice your mind. Is it busy, or quiet?','अपने मन पर ध्यान दीजिए। क्या यह व्यस्त है, या शांत?',5],
['Whatever you find, simply notice it, without judging.','जो भी हो, बस उसे देखिए, बिना कोई राय बनाए।',4],
['Breathe in, and feel the air fill your lungs.','साँस अंदर लीजिए, और फेफड़ों में हवा भरते हुए महसूस कीजिए।',4],
['Breathe out, and feel your body relax.','साँस बाहर छोड़िए, और शरीर को ढीला होते हुए महसूस कीजिए।',5],
['Listen to the sounds around you for a few breaths.','कुछ साँसों तक आसपास की आवाज़ों को सुनिए।',8],
['Feel grateful for this small moment of rest.','आराम के इस छोटे से पल के लिए आभार महसूस कीजिए।',5],
['Ask yourself gently: what do I need right now?','धीरे से ख़ुद से पूछिए: मुझे अभी किस चीज़ की ज़रूरत है?',6],
['Take one more slow breath.','एक और धीमी साँस लीजिए।',4],
['And continue your day, with calm and care.','और अपने दिन को शांति और ध्यान के साथ आगे बढ़ाइए।',2]]}];
M.forEach(m=>{m.L[m.L.length-1][2]=3;m.L.push(m.id==='sleep'?['Thank you. Namaste. Sleep well, and good night.','धन्यवाद। नमस्ते। चैन से सोइए, शुभ रात्रि।',3]:['Thank you. Namaste. Have a great day.','धन्यवाद। नमस्ते। आपका दिन शुभ हो।',3])});
const Q={
stress:[{q:['Where did you feel the tension?','तनाव कहाँ महसूस हुआ?'],c:[['Shoulders','कंधे'],['Jaw','जबड़ा'],['Neck','गर्दन'],['Chest','सीना'],['Stomach','पेट'],['Head','सिर']]},{q:['What are you letting go of today?','आज आप क्या छोड़ रहे हैं?'],c:[['Work worry','काम की चिंता'],['Money worry','पैसों की चिंता'],['An argument','कोई बहस'],['Too much to do','बहुत सारे काम'],['Health worry','सेहत की चिंता']]}],
focus:[{q:['What usually distracts you?','आपका ध्यान अक्सर किससे भटकता है?'],c:[['Phone','फ़ोन'],['Noise','शोर'],['Worries','चिंताएँ'],['Tiredness','थकान'],['Too many tasks','बहुत सारे काम']]},{q:['The one thing you will do next','अगला एक काम जो आप करेंगे']}],
sleep:[{q:['What is on your mind tonight?','आज रात मन में क्या है?'],c:[['Work','काम'],['Family','परिवार'],['Money','पैसा'],['Health','सेहत'],['Nothing much','कुछ ख़ास नहीं']]},{q:['One good thing from today','आज की एक अच्छी बात']}],
restless:[{q:['What did you hear?','आपने क्या सुना?'],c:[['Fan','पंखा'],['Traffic','ट्रैफ़िक'],['Birds','पंछी'],['Voices','आवाज़ें'],['Rain','बारिश'],['Silence','सन्नाटा']]},{q:['What did you smell?','आपको किसकी ख़ुशबू आई?'],c:[['Tea / coffee','चाय / कॉफ़ी'],['Food','खाना'],['Flowers','फूल'],['Fresh air','ताज़ी हवा'],['Agarbatti','अगरबत्ती'],['Nothing','कुछ नहीं']]},{q:['What did you see or feel?','आपने क्या देखा या महसूस किया?']}],
low:[{q:['What comforted you recently?','हाल में किस चीज़ ने सुकून दिया?'],c:[['A cup of tea','एक कप चाय'],['A song','कोई गाना'],['A friend','कोई दोस्त'],['Family','परिवार'],['Prayer','प्रार्थना'],['A walk','टहलना']]},{q:['One kind thing you will do for yourself today','आज आप अपने लिए एक अच्छा काम क्या करेंगे']}],
pause:[{q:['What do you need right now?','अभी आपको किस चीज़ की ज़रूरत है?'],c:[['Rest','आराम'],['Water','पानी'],['A walk','टहलना'],['Talk to someone','किसी से बात'],['Quiet time','शांत समय'],['Food','खाना']]},{q:['What are you grateful for today?','आज आप किस बात के लिए आभारी हैं?']}]};
/* ---------------- illustrations ---------------- */
function sit(cx,cy,s){return `<g transform="translate(${cx} ${cy}) scale(${s})"><ellipse cx="0" cy="58" rx="62" ry="10" fill="#000" opacity=".12"/><path d="M-58 52q8-22 40-24h36q32 2 40 24q-26 10-58 10t-58-10z" fill="#8c1a55"/><path d="M-30 -8q30-14 60 0l8 44q-38 12-76 0z" fill="#b0306f"/><path d="M-30 -2q-22 22-8 42l14-2q-10-14 2-28z" fill="#c24a85"/><path d="M30 -2q22 22 8 42l-14-2q10-14-2-28z" fill="#c24a85"/><circle cx="-14" cy="40" r="7" fill="#f2c9a8"/><circle cx="14" cy="40" r="7" fill="#f2c9a8"/><rect x="-7" y="-22" width="14" height="14" rx="5" fill="#e9b892"/><circle cx="0" cy="-42" r="22" fill="#f2c9a8"/><path d="M-22 -46q2-22 22-22t22 22q-8-12-22-12t-22 12z" fill="#3b2433"/><path d="M-9 -40q4 3 8 0M3 -40q4 3 8 0" stroke="#3b2433" stroke-width="2" fill="none" stroke-linecap="round"/><path d="M-5 -31q5 4 10 0" stroke="#b0306f" stroke-width="2" fill="none" stroke-linecap="round"/></g>`}
function lie(cx,cy,s){return `<g transform="translate(${cx} ${cy}) scale(${s})"><rect x="-110" y="20" width="220" height="18" rx="9" fill="#2c2350"/><rect x="-108" y="4" width="44" height="20" rx="10" fill="#e8e3f5"/><circle cx="-80" cy="2" r="17" fill="#f2c9a8"/><path d="M-97 0q0-19 17-19t15 13q-11-6-32 6z" fill="#3b2433"/><path d="M-86 2q3 2 6 0" stroke="#3b2433" stroke-width="2" fill="none" stroke-linecap="round"/><path d="M-62 6q60-10 150 2q8 6 0 14q-90 6-150 0z" fill="#b48ad8"/><path d="M-62 6q40-8 80-2v14q-40 2-80-2z" fill="#9c6cc8"/></g>`}
const flower=(x,y,c)=>`<g transform="translate(${x} ${y})"><path d="M0 0v16" stroke="#6a9a5b" stroke-width="2"/><g fill="${c}"><circle cx="0" cy="-5" r="4"/><circle cx="5" cy="0" r="4"/><circle cx="0" cy="5" r="4"/><circle cx="-5" cy="0" r="4"/></g><circle r="3" fill="#ffd36b"/></g>`;
const bfly=(x,y,c,d)=>`<g class="float" style="animation-delay:${d}s"><g transform="translate(${x} ${y})"><ellipse cx="-6" cy="0" rx="7" ry="5" fill="${c}"/><ellipse cx="6" cy="0" rx="7" ry="5" fill="${c}"/><rect x="-1" y="-5" width="2" height="10" rx="1" fill="#5a3b4a"/></g></g>`;
const stars=(n,seed,op)=>Array.from({length:n},(_,i)=>`<circle class="tw" style="animation-delay:${(i%7)*.4}s" cx="${(i*97+seed)%640}" cy="${(i*53+seed)%190+10}" r="${i%3?1.2:2}" fill="#fff" opacity="${op}"/>`).join('');
const fl=a=>a.map(f=>flower(...f)).join('');
const SC={
dusk:{bg:['#f5c6d6','#c9b4e6'],bg2:['#3b3170','#9b7cc0'],art:`<circle class="mv" data-dy="205" cx="500" cy="100" r="34" fill="#ffe2ec" opacity=".9"/><path d="M0 250q160-50 320-10t320-20v140H0z" fill="#b48ec9" opacity=".7"/><path d="M0 290q200-40 360 0t280-10v80H0z" fill="#9a6fb4"/><g class="drift" opacity=".8"><ellipse cx="80" cy="70" rx="46" ry="14" fill="#fff"/><ellipse cx="110" cy="62" rx="30" ry="12" fill="#fff"/></g><g class="drift" style="animation-duration:60s;animation-delay:-25s" opacity=".6"><ellipse cx="60" cy="120" rx="40" ry="11" fill="#fff"/></g>`,late:`${stars(26,11,1)}<path d="M150 50a26 26 0 1 0 22 40a20 20 0 1 1-22-40z" fill="#fff3c8"/>`},
sunrise:{bg:['#ffe4c2','#fff6e8'],bg2:['#bfe0f7','#fff8ee'],early:`<g stroke="#e9a35b" stroke-width="2" fill="none" opacity=".6"><path d="M100 120l14 6 14-6M150 100l12 5 12-5"/></g>`,art:`<g class="mv" data-dy="-130"><g class="rise"><circle cx="320" cy="250" r="90" fill="#ffd27a" opacity=".35"/><circle cx="320" cy="250" r="58" fill="#ffc35a"/></g></g><path d="M0 260q160-30 320-6t320 0v106H0z" fill="#f2b3a0"/><path d="M0 300q200-30 340 0t300-6v66H0z" fill="#e48f86"/>`,late:`<g class="drift" style="animation-duration:70s" opacity=".9"><ellipse cx="60" cy="80" rx="50" ry="14" fill="#fff"/><ellipse cx="96" cy="70" rx="32" ry="12" fill="#fff"/></g><g class="float" stroke="#7a6a8a" stroke-width="2" fill="none"><path d="M460 110l12 6 12-6M500 90l10 5 10-5M430 80l9 4 9-4"/></g>${fl([[90,302,'#fff'],[130,312,'#ffd6e0'],[520,306,'#fff'],[560,316,'#ffd6e0']])}`},
night:{bg:['#1d1a46','#4b3a7a'],bg2:['#0e0c2c','#2a2152'],art:`<g class="mv" data-dx="-260" data-dy="40"><path d="M520 60a36 36 0 1 0 30 56a28 28 0 1 1-30-56z" fill="#fff3c8"/></g>${stars(40,0,1)}<path d="M0 300q160-20 320 0t320-10v70H0z" fill="#171437"/>`,late:`${stars(30,37,.7)}<g opacity=".25"><ellipse cx="120" cy="130" rx="80" ry="10" fill="#b8a8ff"/><ellipse cx="480" cy="170" rx="90" ry="9" fill="#b8a8ff"/></g>`},
rain:{bg:['#8fa6b8','#cfdbe4'],bg2:['#bfe1f6','#f4f9fc'],early:`<rect width="640" height="360" fill="#5d7486" opacity=".25"/><g class="rain" stroke="#ffffff" stroke-width="1.6" opacity=".55">${Array.from({length:36},(_,i)=>`<line x1="${(i*37)%640}" y1="0" x2="${(i*37)%640-6}" y2="22" style="animation-delay:-${(i%9)*.13}s;animation-duration:${1+(i%4)*.15}s"/>`).join('')}</g>`,art:`<g opacity=".9"><ellipse cx="160" cy="60" rx="90" ry="26" fill="#eef3f6"/><ellipse cx="220" cy="48" rx="60" ry="22" fill="#eef3f6"/><ellipse cx="470" cy="70" rx="100" ry="26" fill="#eef3f6"/></g><path d="M0 300q200-14 320 0t320-6v66H0z" fill="#7c93a4"/><ellipse cx="180" cy="320" rx="60" ry="6" fill="#bdd0dc" opacity=".6"/><ellipse cx="470" cy="330" rx="80" ry="7" fill="#bdd0dc" opacity=".6"/>`,late:`<g fill="none" stroke-width="9" opacity=".5"><path d="M130 300a190 190 0 0 1 380 0" stroke="#f7a6a6"/><path d="M139 300a181 181 0 0 1 362 0" stroke="#f9d585"/><path d="M148 300a172 172 0 0 1 344 0" stroke="#a9dca1"/><path d="M157 300a163 163 0 0 1 326 0" stroke="#9fcdf2"/></g><circle cx="565" cy="55" r="28" fill="#ffe08a" opacity=".95"/><path d="M0 300q200-14 320 0t320-6v66H0z" fill="#8fb39a"/>${fl([[70,304,'#fff'],[560,306,'#f6a6c1']])}`},
warm:{bg:['#ffd7c4','#ffeedd'],bg2:['#ffc3a8','#fff6ea'],art:`<g class="spin" opacity=".35">${Array.from({length:16},(_,i)=>`<path d="M320 150L${320+400*Math.cos(i*Math.PI/8)} ${150+400*Math.sin(i*Math.PI/8)}L${320+400*Math.cos(i*Math.PI/8+.12)} ${150+400*Math.sin(i*Math.PI/8+.12)}z" fill="#ffb98f"/>`).join('')}</g><circle cx="320" cy="150" r="110" fill="#fff1e6" opacity=".6"/>${[[110,120],[540,90],[480,230],[150,240]].map((p,i)=>`<g class="float" style="animation-delay:${i*1.7}s"><path transform="translate(${p[0]} ${p[1]}) scale(.9)" d="M0 6c-6-10-20-4-14 6l14 12 14-12c6-10-8-16-14-6z" fill="#f08aa6" opacity=".7"/></g>`).join('')}<path d="M0 305q200-20 320 0t320-8v63H0z" fill="#f3b8a0"/>`,late:`${fl([[70,304,'#f08aa6'],[110,316,'#ffb36b'],[520,302,'#f08aa6'],[565,316,'#ffd36b'],[602,302,'#c98ae0']])}${[[220,70],[420,60],[330,36]].map((p,i)=>`<g class="float" style="animation-delay:${i*1.3}s"><path transform="translate(${p[0]} ${p[1]}) scale(.7)" d="M0 6c-6-10-20-4-14 6l14 12 14-12c6-10-8-16-14-6z" fill="#e8608a" opacity=".6"/></g>`).join('')}`},
leaves:{bg:['#d8ecd9','#f2f8ef'],bg2:['#cfe8f6','#f4faf1'],art:`<path d="M0 270q160-36 320-8t320-12v110H0z" fill="#b5d6b2"/><path d="M0 305q200-24 340 0t300-8v63H0z" fill="#8dbe8c"/>${Array.from({length:9},(_,i)=>`<g class="fall" style="animation-delay:-${i*1.6}s;animation-duration:${12+i%4*2}s"><path transform="translate(${40+i*70} 0)" d="M0 0q12-12 24 0q-12 12-24 0z" fill="${i%2?'#7fb07c':'#a7cf8f'}"/></g>`).join('')}`,late:`${bfly(130,140,'#f6a6c1',0)}${bfly(500,110,'#ffd27a',1.5)}${bfly(430,190,'#b9a3f0',3)}${fl([[60,304,'#fff'],[100,316,'#f6a6c1'],[540,306,'#ffd27a'],[590,318,'#fff']])}`}};
let gid=0;function scene(m,mini){const s=SC[m.sc],G='g'+(++gid),fig=m.fig==='lie'?lie(330,250,1.05):sit(320,232,1.15),ax=m.fig==='lie'?250:320,ay=m.fig==='lie'?236:196;
 const grad=(id,c)=>`<linearGradient id="${id}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${c[0]}"/><stop offset="1" stop-color="${c[1]}"/></linearGradient>`;
 return `<svg class="scene" viewBox="0 0 640 360" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><defs>${grad(G,s.bg)}${mini?'':grad(G+'b',s.bg2)}</defs><rect width="640" height="360" fill="url(#${G})"/>${mini?'':`<rect class="bg2" width="640" height="360" fill="url(#${G}b)" opacity="0"/>`}${s.early?`<g class="early">${s.early}</g>`:''}${s.art}${mini?'':`<g class="late" opacity="0">${s.late}</g><g id="aura"><circle cx="${ax}" cy="${ay}" r="120" fill="#fff" opacity=".16"/><circle cx="${ax}" cy="${ay}" r="84" fill="#fff" opacity=".2"/></g>`}${fig}</svg>`}
const face=k=>{const e={s1:'<path d="M16 35q8-7 16 0"/>',s2:'<path d="M17 34q7-3 14 0"/>',s3:'<path d="M17 33h14"/>',s4:'<path d="M17 31q7 4 14 0"/>',s5:'<path d="M16 30q8 8 16 0"/>'}[k];const eyes=k==='s5'?'<path d="M14 24q4-3 8 0M26 24q4-3 8 0"/>':'<circle cx="18" cy="24" r="1.6" fill="currentColor"/><circle cx="30" cy="24" r="1.6" fill="currentColor"/>';
 return `<svg viewBox="0 0 48 48"><circle cx="24" cy="25" r="19" fill="var(--lil)"/><g fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">${eyes}${e}</g></svg>`};
/* ---------------- state + i18n ---------------- */
let lang='en';try{lang=localStorage.getItem('yk_med_lang')||'en'}catch(e){}
const tx=k=>T[lang][k];
const est=(m,i)=>{const s=m.L[i][lang==='hi'?1:0];return Math.max(2,s.length/(lang==='hi'?11:13.5))+m.L[i][2]};
const totalOf=m=>m.L.reduce((a,_,i)=>a+est(m,i),0);
const fmt=s=>{s=Math.max(0,Math.round(s));return Math.floor(s/60)+':'+String(s%60).padStart(2,'0')};
function applyLang(){document.documentElement.lang=lang;document.querySelectorAll('[data-t]').forEach(e=>e.textContent=tx(e.dataset.t));$('savedNote').textContent=cloud?tx('savedCloud'):tx('saved');$('accountLink').hidden=cloud;$('accountLink').textContent=tx('sync');
 document.querySelectorAll('.lang button').forEach(b=>b.setAttribute('aria-pressed',b.dataset.l===lang));renderLib();if(cur){$('pT').textContent=cur.t[li()];resetPlayer()}}
const li=()=>lang==='hi'?1:0;
function renderLib(){const hr=new Date().getHours(),gi=hr<12?0:hr<17?1:hr<21?2:3,rm=M.find(m=>m.id===['focus','pause','stress','sleep'][gi]);
 $('greet').textContent=tx('g')[gi];$('rec').dataset.m=rm.id;$('rec').innerHTML=`<div class="th">${scene(rm,true)}</div><div><small>${tx('rec')}</small><b>${rm.t[li()]}</b><em>${tx('start')} \u00B7 ${Math.round(totalOf(rm)/60)} ${tx('min')} \u2192</em></div>`;
 const n=streak(load());$('stk').hidden=!n;$('stk').textContent='\u{1F525} '+n+' '+tx('streak');$('lib').innerHTML=M.map(m=>`<button class="tile" type="button" data-m="${m.id}"><div class="th">${scene(m,true)}<div class="pl"><span><svg viewBox="0 0 24 24"><path d="M7 5l13 7-13 7z"/></svg></span></div><span class="du">${Math.round(totalOf(m)/60)} ${tx('min')}</span></div><div class="tb"><small>${m.tag[li()]}</small><b>${m.t[li()]}</b><span>${m.d[li()]}</span></div></button>`).join('')}
document.querySelector('.lang').addEventListener('click',e=>{const b=e.target.closest('button');if(!b||b.dataset.l===lang)return;lang=b.dataset.l;try{localStorage.setItem('yk_med_lang',lang)}catch(e){}stopPlay();applyLang()});
$('rec').addEventListener('click',()=>openM(M.find(m=>m.id===$('rec').dataset.m)));
$('remBtn').addEventListener('click',()=>{$('rem').hidden=!$('rem').hidden});
$('remGo').addEventListener('click',()=>{const[h,mi]=($('remT').value||'07:00').split(':'),d=new Date();d.setHours(+h,+mi,0,0);if(d<new Date())d.setDate(d.getDate()+1);const z=n=>String(n).padStart(2,'0'),dt=`${d.getFullYear()}${z(d.getMonth()+1)}${z(d.getDate())}T${z(d.getHours())}${z(d.getMinutes())}00`;
 const ics=['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//YuktiOne//Meditations//EN','BEGIN:VEVENT','UID:yk-med-'+Date.now()+'@yuktione.in','DTSTAMP:'+new Date().toISOString().replace(/[-:]/g,'').slice(0,15)+'Z','DTSTART:'+dt,'DURATION:PT5M','RRULE:FREQ=DAILY','SUMMARY:'+tx('icsT'),'DESCRIPTION:'+tx('icsD'),'BEGIN:VALARM','TRIGGER:PT0M','ACTION:DISPLAY','DESCRIPTION:'+tx('icsT'),'END:VALARM','END:VEVENT','END:VCALENDAR'].join('\r\n');
 const fb=()=>{const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([ics],{type:'text/calendar'}));a.download='daily-calm-reminder.ics';document.body.appendChild(a);a.click();a.remove()};const dl=window.__dl;(dl?dl.save({filename:'daily-calm-reminder.ics',data:ics}):Promise.resolve(fb())).then(()=>{toast(tx('remOk'));$('rem').hidden=true}).catch(()=>{})});
try{window.claude&&window.claude.use&&window.claude.use('downloads').then(d=>{window.__dl=d}).catch(()=>{})}catch(e){}
$('lib').addEventListener('click',e=>{const b=e.target.closest('.tile');if(b)openM(M.find(m=>m.id===b.dataset.m))});
/* ---------------- voice ---------------- */
const TTS='speechSynthesis' in window;let voices=[];
function loadV(){if(TTS)voices=speechSynthesis.getVoices()}if(TTS){loadV();speechSynthesis.onvoiceschanged=loadV}
function voiceFor(){if(!TTS)return null;const want=lang==='hi'?/^hi/i:/^en/i;const v=voices.filter(x=>want.test(x.lang));
 return lang==='hi'?(v.find(x=>/google/i.test(x.name))||v[0]||null):(v.find(x=>/en-IN/i.test(x.lang))||v.find(x=>/female|samantha|zira|google uk english female/i.test(x.name))||v[0]||null)}
/* ---------------- music ---------------- */
let ac=null,amb=null;
function actx(){try{ac=ac||new (window.AudioContext||window.webkitAudioContext)()}catch(e){}return ac}
const CH=[[130.81,164.81,196,246.94],[110,130.81,164.81,196],[87.31,110,130.81,164.81],[98,123.47,146.83,196]],BELL=[523.25,587.33,659.25,783.99,880];
const volv=()=>+$('mVol').value/100*.3;
function musicStart(){const a=actx();if(!a||amb)return;const g=a.createGain();g.gain.value=0;const lp=a.createBiquadFilter();lp.type='lowpass';lp.frequency.value=1300;lp.connect(g).connect(a.destination);
 const m={g,t1:0,t2:0};amb=m;g.gain.linearRampToValueAtTime(volv(),a.currentTime+3);let ci=0;
 const pad=()=>{if(a.state!=='running'||amb!==m)return;const t=a.currentTime;CH[ci++%4].forEach((f,k)=>['sine','triangle'].forEach((tp,j)=>{const o=a.createOscillator(),v=a.createGain();o.type=tp;o.frequency.value=f*(j?2:1);o.detune.value=(k-1.5)*4;v.gain.setValueAtTime(0,t);v.gain.linearRampToValueAtTime(j?.02:.055,t+2.5);v.gain.setValueAtTime(j?.02:.055,t+7);v.gain.linearRampToValueAtTime(0,t+10.5);o.connect(v).connect(lp);o.start(t);o.stop(t+11)}))};
 const bell=()=>{if(a.state!=='running'||amb!==m||Math.random()<.4)return;const t=a.currentTime,o=a.createOscillator(),v=a.createGain();o.type='sine';o.frequency.value=BELL[Math.floor(Math.random()*5)];v.gain.setValueAtTime(0,t);v.gain.linearRampToValueAtTime(.04,t+.04);v.gain.exponentialRampToValueAtTime(.0001,t+4);o.connect(v).connect(g);o.start(t);o.stop(t+4.2)};
 pad();m.t1=setInterval(pad,8000);m.t2=setInterval(bell,3200)}
function musicStop(){if(!amb||!ac)return;const m=amb;amb=null;clearInterval(m.t1);clearInterval(m.t2);try{m.g.gain.cancelScheduledValues(ac.currentTime);m.g.gain.setValueAtTime(m.g.gain.value,ac.currentTime);m.g.gain.linearRampToValueAtTime(0,ac.currentTime+1.5)}catch(e){}setTimeout(()=>{try{m.g.disconnect()}catch(e){}},1700)}
$('mVol').addEventListener('input',()=>{if(amb&&ac)amb.g.gain.setTargetAtTime(volv(),ac.currentTime,.2)});
function chime(){const a=actx();if(!a)return;[528,792].forEach((f,i)=>{const o=a.createOscillator(),g=a.createGain();o.frequency.value=f;g.gain.setValueAtTime(0,a.currentTime);g.gain.linearRampToValueAtTime(.16/(i+1),a.currentTime+.05);g.gain.exponentialRampToValueAtTime(.0001,a.currentTime+3);o.connect(g).connect(a.destination);o.start();o.stop(a.currentTime+3)})}
/* ---------------- player ---------------- */
let cam=null,cur=null,idx=0,playing=false,gen=0,starts=[],TOT=0,el=0,lineT0=0,lineEl0=0,raf=0,voiceOn=true,timer=0,safety=0,t0=0;
const IN=4,OUT=6;
function openM(m){cur=m;$('pT').textContent=m.t[li()];$('scn').innerHTML=scene(m);const sv=$('scn').querySelector('svg');cam={svg:sv,bg2:sv.querySelector('.bg2'),late:[...sv.querySelectorAll('.late')],early:[...sv.querySelectorAll('.early')],mv:[...sv.querySelectorAll('.mv')]};resetPlayer();go('s2')}
function resetPlayer(){stopPlay();starts=[];let a=0;cur.L.forEach((_,i)=>{starts.push(a);a+=est(cur,i)});TOT=a;idx=0;el=0;$('tTot').textContent=fmt(TOT);$('subT').textContent=cur.L[0][li()];$('br').textContent='';$('big').hidden=false;
 $('warn').hidden=true;if(!TTS){$('warn').textContent=tx('noTTS');$('warn').hidden=false}else if(!voiceFor()&&voices.length){$('warn').textContent=lang==='hi'?tx('noVoice'):tx('noTTS');$('warn').hidden=false}
 setPP();paint();cancelAnimationFrame(raf);raf=requestAnimationFrame(loop)}
function setPP(){$('ppI').innerHTML=playing?'<path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/>':'<path d="M8 5l12 7-12 7z"/>';$('pp').setAttribute('aria-label',playing?'Pause':'Play');$('big').hidden=playing||el>0}
function showLine(i){const p=$('subT');p.style.opacity=0;setTimeout(()=>{p.textContent=cur.L[i][li()];p.style.opacity=1},250)}
function playLine(i){clearTimeout(timer);clearTimeout(safety);if(i>=cur.L.length){finish();return}const my=++gen;idx=i;lineEl0=starts[i];lineT0=performance.now();el=starts[i];showLine(i);
 const next=()=>{if(my!==gen)return;clearTimeout(safety);timer=setTimeout(()=>{if(my===gen)playLine(i+1)},cur.L[i][2]*1000)};
 const v=voiceOn&&TTS?voiceFor():null;
 if(v){try{speechSynthesis.cancel();const u=new SpeechSynthesisUtterance(cur.L[i][li()]);u.voice=v;u.lang=v.lang;u.rate=lang==='hi'?.82:.85;u.pitch=1;u.onend=next;u.onerror=next;speechSynthesis.speak(u);safety=setTimeout(next,(est(cur,i)-cur.L[i][2]+6)*1000)}catch(e){timer=setTimeout(()=>{if(my===gen)playLine(i+1)},est(cur,i)*1000)}}
 else timer=setTimeout(()=>{if(my===gen)playLine(i+1)},est(cur,i)*1000)}
function play(){const a=actx();a&&a.resume&&a.resume();playing=true;t0=performance.now();musicStart();playLine(idx);setPP()}
function pause(){playing=false;gen++;clearTimeout(timer);clearTimeout(safety);if(TTS)speechSynthesis.cancel();if(ac&&amb)ac.suspend();setPP()}
function stopPlay(){playing=false;gen++;clearTimeout(timer);clearTimeout(safety);if(TTS)speechSynthesis.cancel();musicStop();if(ac&&ac.state==='suspended')ac.resume();cancelAnimationFrame(raf)}
function toggle(){if(playing)pause();else{if(ac&&ac.state==='suspended')ac.resume();play()}}
$('pp').addEventListener('click',toggle);$('big').addEventListener('click',toggle);
$('vBtn').addEventListener('click',()=>{voiceOn=!voiceOn;$('vBtn').setAttribute('aria-pressed',voiceOn);if(playing){playLine(idx)}});
$('track').addEventListener('click',e=>{const r=$('track').getBoundingClientRect(),t=(e.clientX-r.left)/r.width*TOT;let i=0;while(i<starts.length-1&&starts[i+1]<=t)i++;idx=i;el=starts[i];if(playing)playLine(i);else{$('subT').textContent=cur.L[i][li()];paint()}});
$('fs').addEventListener('click',()=>{const p=$('pv');try{document.fullscreenElement?document.exitFullscreen():p.requestFullscreen().catch(()=>{})}catch(e){}});
function paint(){const p=Math.min(1,el/TOT);$('tFill').style.width=p*100+'%';$('tKnob').style.left=p*100+'%';$('tNow').textContent=fmt(el)}
function loop(t){if(playing){el=Math.min(lineEl0+(t-lineT0)/1000,(starts[idx+1]??TOT)-.05);}
 const bt=playing?(t-t0)/1000:0,ph=bt%(IN+OUT),inh=ph<IN,k=inh?ph/IN:1-(ph-IN)/OUT,e=.5-Math.cos(Math.PI*k)/2;
 const au=document.getElementById('aura');if(au){const c=cur.fig==='lie'?[250,236]:[320,196];au.setAttribute('transform',`translate(${c[0]} ${c[1]}) scale(${.85+.3*e}) translate(${-c[0]} ${-c[1]})`)}
 const pr=TOT?Math.min(1,el/TOT):0,cl=x=>Math.max(0,Math.min(1,x));
 if(cam){cam.bg2&&cam.bg2.setAttribute('opacity',cl(pr*1.15).toFixed(3));cam.late.forEach(n=>n.setAttribute('opacity',cl((pr-.3)/.45).toFixed(3)));cam.early.forEach(n=>n.setAttribute('opacity',(1-cl((pr-.25)/.45)).toFixed(3)));cam.mv.forEach(n=>n.setAttribute('transform',`translate(${(+n.dataset.dx||0)*pr} ${(+n.dataset.dy||0)*pr})`));cam.svg.style.transform=`scale(${(1+.07*pr).toFixed(4)})`}
 $('br').textContent=playing?(inh?tx('in'):tx('out')):'';$('br').style.visibility=playing?'visible':'hidden';paint();raf=requestAnimationFrame(loop)}
$('pBack').addEventListener('click',()=>{stopPlay();go('s1')});
/* ---------------- finish + reflection ---------------- */
let after=null,ask=null,doneMin=1;
function finish(){const sec=Math.round(el)||Math.round(TOT);stopPlay();chime();doneMin=Math.max(1,Math.round(TOT/60));after=null;
 $('dTh').innerHTML=scene(cur,true);$('dT').textContent=(cur.id==='sleep'?tx('byeN'):tx('bye'))+' \u00B7 '+cur.t[li()];jsel=Q[cur.id].map(()=>[]);jtxt=Q[cur.id].map(()=>'');$('save').disabled=false;renderScale();renderJournal();go('s3')}
function renderScale(){$('scale').innerHTML=['s1','s2','s3','s4','s5'].map((s,k)=>`<button class="sc" type="button" data-k="${k}" aria-pressed="${after===k}">${face(s)}${tx('scale')[k]}</button>`).join('')}
$('scale').addEventListener('click',e=>{const b=e.target.closest('.sc');if(b){after=+b.dataset.k;renderScale()}});
const KEY='yk_med_history';
const load=()=>cloud?serverEntries:(()=>{try{return JSON.parse(localStorage.getItem(KEY))||[]}catch(e){return[]}})();
const store=l=>{try{localStorage.setItem(KEY,JSON.stringify(l));return true}catch(e){return false}};
function toast(t){const e=$('toast');e.textContent=t;e.classList.add('on');clearTimeout(e._t);e._t=setTimeout(()=>e.classList.remove('on'),1800)}
let jsel=[],jtxt=[];
function renderJournal(){$('jr').innerHTML=`<p class="jh">\u270E ${tx('jt')}</p><div class="jg">${Q[cur.id].map((q,i)=>`<div class="jq"><b>${q.q[li()]}</b>${q.c?`<div class="chips">${q.c.map((c,k)=>`<button class="chip" type="button" data-q="${i}" data-k="${k}" aria-pressed="${jsel[i].includes(k)}">${c[li()]}</button>`).join('')}</div>`:''}<input type="text" data-q="${i}" maxlength="200" placeholder="${q.c?tx('jp'):tx('jp').replace(/^\S+\s\S+\s/,'')}" value="${esc(jtxt[i]||'')}"></div>`).join('')}</div>`}
$('jr').addEventListener('click',e=>{const b=e.target.closest('.chip');if(!b)return;const a=jsel[+b.dataset.q],k=+b.dataset.k,x=a.indexOf(k);x<0?a.push(k):a.splice(x,1);b.setAttribute('aria-pressed',x<0)});
$('jr').addEventListener('input',e=>{if(e.target.dataset.q!=null)jtxt[+e.target.dataset.q]=e.target.value});
$('save').addEventListener('click',async()=>{const btn=$('save'),entry={t:Date.now(),id:cur.id,min:doneMin,after,lang,j:jsel.map((c,i)=>({c:[...c],t:(jtxt[i]||'').trim().slice(0,200)}))};btn.disabled=true;try{if(cloud){const response=await fetch(app.dataset.saveUrl,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(entry)});if(response.status===401){window.location.assign(app.dataset.loginUrl);return}if(!response.ok)throw new Error('Meditation session save failed with HTTP '+response.status);const payload=await response.json();serverEntries.unshift(payload.entry);serverEntries=serverEntries.slice(0,200)}else{const l=load();l.unshift(entry);if(!store(l.slice(0,200)))throw new Error('Meditation history could not be stored in this browser')}const n=streak(load());toast([3,7,14,21,30].includes(n)?tx('mile').replace('{n}',n):tx('ok'))}catch(error){console.error(error);btn.disabled=false;toast(tx('saveError'))}});
/* ---------------- history ---------------- */
const dkey=t=>{const d=new Date(t);return d.getFullYear()+'-'+d.getMonth()+'-'+d.getDate()};
function streak(l){const s=new Set(l.map(h=>dkey(h.t)));let n=0,d=new Date();if(!s.has(dkey(d)))d.setDate(d.getDate()-1);while(s.has(dkey(d))){n++;d.setDate(d.getDate()-1)}return n}
function jl(h){const qs=Q[h.id];if(!h.j||!qs)return'';const r=h.j.map((a,i)=>{const q=qs[i];if(!q)return'';const ps=(a.c||[]).map(k=>q.c&&q.c[k]?q.c[k][li()]:'').filter(Boolean);if(a.t)ps.push('\u201C'+esc(a.t)+'\u201D');return ps.length?`<div><span>${q.q[li()].replace(/[?\uFF1F]$/,'')}:</span> ${ps.join(', ')}</div>`:''}).join('');return r?`<div class="jl">${r}</div>`:''}
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function hist(){const l=load(),mins=l.reduce((a,h)=>a+(+h.min||0),0),loc=lang==='hi'?'hi-IN':'en-IN';
 $('stats').innerHTML=`<div class="st"><b>${streak(l)}</b><span>${tx('streak')}</span></div><div class="st"><b>${l.length}</b><span>${tx('sess')}</span></div><div class="st"><b>${mins}</b><span>${tx('mins')}</span></div>`;
 const s=new Set(l.map(h=>dkey(h.t))),w=[];for(let i=6;i>=0;i--){const d=new Date();d.setDate(d.getDate()-i);w.push(`<div><i class="${s.has(dkey(d))?'on':''}"></i>${d.toLocaleDateString(loc,{weekday:'short'})}</div>`)}$('week').innerHTML=w.join('');const rt=l.filter(h=>h.after!=null),gd=rt.filter(h=>h.after>=3).length;$('ins').hidden=!rt.length;$('ins').textContent=tx('better').replace('{a}',gd).replace('{b}',rt.length);
 $('hl').innerHTML=l.length?l.map(h=>{const m=M.find(x=>x.id===h.id)||M[0],d=new Date(h.t).toLocaleDateString(loc,{day:'numeric',month:'short'});
  const key=h.entry??h.t,act=ask==key?`<span><button class="x" type="button" data-no>${tx('keep')}</button><button class="x yes" type="button" data-yes="${key}">${tx('del')}</button></span>`:`<button class="x" type="button" data-del="${key}">${tx('del')}</button>`;
  return `<div class="hi2"><div class="th">${scene(m,true)}</div><b>${m.t[li()]} \u00B7 ${h.min} ${tx('min')}</b>${act}<div class="m">${d}${h.after!=null?' \u00B7 '+tx('scale')[h.after]:''}${h.note?' \u00B7 \u201C'+esc(h.note)+'\u201D':''}</div>${jl(h)}</div>`}).join(''):`<div class="empty">${tx('empty')}</div>`}
$('hl').addEventListener('click',async e=>{const b=e.target.closest('button');if(!b)return;if(b.dataset.del){ask=b.dataset.del;hist()}if(b.hasAttribute('data-no')){ask=null;hist()}if(b.dataset.yes){const key=b.dataset.yes;try{if(cloud){const response=await fetch(app.dataset.deleteUrl.replace('__SESSION__',encodeURIComponent(key)),{method:'DELETE',credentials:'same-origin',headers:{'Accept':'application/json','X-CSRF-TOKEN':csrf}});if(!response.ok)throw new Error('Meditation session delete failed with HTTP '+response.status);serverEntries=serverEntries.filter(entry=>String(entry.entry)!==String(key))}else if(!store(load().filter(entry=>String(entry.t)!==String(key))))throw new Error('Meditation history could not be updated in this browser');ask=null;hist()}catch(error){console.error(error);toast(tx('deleteError'))}}});
/* ---------------- navigation ---------------- */
let prev='s1';
function go(id){const now=document.querySelector('.screen.on').id;if(id==='s4'&&now!=='s4')prev=now==='s2'?'s1':now;if(now==='s2'&&id!=='s2')stopPlay();['s1','s2','s3','s4'].forEach(s=>$(s).classList.toggle('on',s===id));if(id==='s4')hist();if(id==='s1')renderLib();window.scrollTo({top:0,behavior:'smooth'})}
document.addEventListener('click',e=>{const b=e.target.closest('[data-go]');if(b)go(b.dataset.go)});
$('hBack').addEventListener('click',()=>go(prev));
applyLang();
}